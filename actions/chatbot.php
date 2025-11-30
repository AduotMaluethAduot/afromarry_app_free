<?php
// Suppress ALL output and errors immediately
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Start output buffering BEFORE anything else
while (ob_get_level() > 0) {
    ob_end_clean();
}
if (!ob_get_level()) {
    ob_start();
}

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Get user if logged in
$user = getCurrentUser();
$user_id = $user ? $user['id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Clear any buffered output
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    // Set JSON headers immediately
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    $data = json_decode(file_get_contents('php://input'), true);
    $message = $data['message'] ?? '';
    $session_id = $data['session_id'] ?? session_id();
    $conversation_history = $data['conversation_history'] ?? [];

    if (empty($message)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Message is required'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Generate AI response (placeholder - would integrate with OpenAI in production)
    try {
        $response = generateAIResponse($message, $conversation_history, $db);
        
        // Ensure we always have a valid response that's different from the input
        if (empty($response) || trim($response) === '' || strtolower(trim($response)) === strtolower(trim($message))) {
            $response = "Thank you for your question! I can help you with:\n\n" .
                       "• **Regional customs** - Ask about marriage customs in East, West, Southern, North, or Central Africa\n" .
                       "• **Tribal customs** - Ask about ANY specific tribe by name (e.g., 'Tell me about Dinka', 'What are Igbo customs?', 'Yoruba traditions')\n" .
                       "• **Dowry information** - Calculations and requirements for specific tribes\n" .
                       "• **Wedding planning** - Timelines and ceremonies\n" .
                       "• **Compatibility** - Inter-tribal marriage guidance\n\n" .
                       "Try asking: 'Tell me about Dinka' or 'What are Igbo customs?'";
        }
    } catch (Exception $e) {
        error_log('Error generating AI response: ' . $e->getMessage());
        error_log('Stack trace: ' . $e->getTraceAsString());
        $response = "I'm sorry, I encountered an error. Please try asking your question again. " .
                   "You can ask me about tribes, regions, dowry, or wedding planning!";
    } catch (Error $e) {
        error_log('Fatal error generating AI response: ' . $e->getMessage());
        $response = "I'm sorry, I encountered a technical error. Please try asking your question again. " .
                   "You can ask me about tribes, regions, dowry, or wedding planning!";
    }

    // Save conversation to database
    try {
        $query = "INSERT INTO chatbot_conversations (user_id, session_id, message, response, message_type, context) 
                 VALUES (:user_id, :session_id, :message, :response, 'user', :context)";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':user_id' => $user_id,
            ':session_id' => $session_id,
            ':message' => $message,
            ':response' => $response,
            ':context' => json_encode($conversation_history)
        ]);

        // Save bot response
        $query = "INSERT INTO chatbot_conversations (user_id, session_id, message, response, message_type) 
                 VALUES (:user_id, :session_id, :message, :response, 'bot')";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':user_id' => $user_id,
            ':session_id' => $session_id,
            ':message' => '',
            ':response' => $response
        ]);
    } catch (Exception $e) {
        // Log error but don't fail the request
        error_log('Error saving chatbot conversation: ' . $e->getMessage());
    }

    // Clear any output buffers before sending JSON
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    echo json_encode([
        'success' => true,
        'response' => $response ?: "I'm sorry, I couldn't generate a response. Please try rephrasing your question."
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Get conversation history
    $session_id = $_GET['session_id'] ?? session_id();
    
    try {
        $query = "SELECT * FROM chatbot_conversations 
                 WHERE session_id = :session_id OR (user_id = :user_id AND user_id IS NOT NULL)
                 ORDER BY created_at ASC
                 LIMIT 50";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':session_id' => $session_id,
            ':user_id' => $user_id
        ]);
        $conversations = $stmt->fetchAll();
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'conversations' => $conversations
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

function generateAIResponse($message, $conversation_history, $db) {
    // Ensure we have a valid message
    if (empty($message) || !is_string($message)) {
        return "Please provide a valid message or question.";
    }
    
    $message_lower = strtolower(trim($message));
    
    // Check for region-specific questions FIRST
    $region_keywords = [
        'east africa' => 'East Africa',
        'east african' => 'East Africa',
        'west africa' => 'West Africa',
        'west african' => 'West Africa',
        'southern africa' => 'Southern Africa',
        'south african' => 'Southern Africa',
        'south africa' => 'Southern Africa',
        'north africa' => 'North Africa',
        'north african' => 'North Africa',
        'central africa' => 'Central Africa',
        'central african' => 'Central Africa'
    ];
    
    $found_region = null;
    foreach ($region_keywords as $keyword => $region_name) {
        if (strpos($message_lower, $keyword) !== false) {
            $found_region = $region_name;
            break;
        }
    }
    
    // Also check for specific countries that map to regions
    if (!$found_region) {
        $country_region_map = [
            'kenya' => 'East Africa',
            'tanzania' => 'East Africa',
            'uganda' => 'East Africa',
            'rwanda' => 'East Africa',
            'ethiopia' => 'East Africa',
            'nigeria' => 'West Africa',
            'ghana' => 'West Africa',
            'senegal' => 'West Africa',
            'mali' => 'West Africa',
            'zimbabwe' => 'Southern Africa',
            'botswana' => 'Southern Africa',
            'namibia' => 'Southern Africa',
            'egypt' => 'North Africa',
            'morocco' => 'North Africa',
            'algeria' => 'North Africa',
            'tunisia' => 'North Africa',
            'cameroon' => 'Central Africa',
            'congo' => 'Central Africa',
            'angola' => 'Central Africa'
        ];
        
        foreach ($country_region_map as $country => $region_name) {
            if (strpos($message_lower, $country) !== false) {
                $found_region = $region_name;
                break;
            }
        }
    }
    
    // Check for marriage customs keywords combined with region context
    if (!$found_region) {
        $customs_keywords = ['marriage customs', 'wedding traditions', 'marriage traditions', 'wedding customs', 'marriage practices', 'customs', 'traditions'];
        $has_customs_keyword = false;
        foreach ($customs_keywords as $keyword) {
            if (strpos($message_lower, $keyword) !== false) {
                $has_customs_keyword = true;
                break;
            }
        }
        
        // If asking about customs/traditions, try to find region context
        if ($has_customs_keyword) {
            foreach ($region_keywords as $keyword => $region_name) {
                if (strpos($message_lower, $keyword) !== false) {
                    $found_region = $region_name;
                    break;
                }
            }
        }
    }
    
    if ($found_region) {
        return generateRegionCustomsResponse($found_region, $db, $message_lower);
    }
    
    // Check for tribe-specific questions - dynamically search database
    $found_tribe = findTribeInMessage($message_lower, $db);
    if ($found_tribe) {
        return generateTribeResponse($found_tribe, $db, $message_lower);
    }

    // Check for dowry-related questions
    if (strpos($message_lower, 'dowry') !== false || strpos($message_lower, 'bride price') !== false) {
        return "Dowry (also called bride price or lobola) varies significantly across African tribes. It can include:\n\n" .
               "• **Livestock** (cattle, goats, sheep)\n" .
               "• **Cash/Money** (negotiable amounts)\n" .
               "• **Goods** (cloth, jewelry, household items)\n" .
               "• **Mahr** (Islamic marriage gift)\n\n" .
               "Would you like me to help you calculate dowry for a specific tribe? You can also use our Dowry Calculator tool!";
    }

    // Check for lobola questions
    if (strpos($message_lower, 'lobola') !== false) {
        return "**Lobola** is a traditional Southern African practice, particularly among Zulu, Xhosa, and Ndebele communities.\n\n" .
               "It typically involves:\n" .
               "• Negotiation between families\n" .
               "• Payment in cattle (10-20 cattle is common) or cash equivalent\n" .
               "• Symbolic gesture of respect and commitment\n\n" .
               "The amount is negotiable and depends on family status, education, and regional customs. Would you like more specific information?";
    }

    // Check for compatibility questions
    if (strpos($message_lower, 'compatibility') !== false || strpos($message_lower, 'inter-tribal') !== false) {
        return "Inter-tribal marriages are beautiful and increasingly common! I can help you with:\n\n" .
               "• Understanding how to combine customs from different tribes\n" .
               "• Dowry fusion recommendations\n" .
               "• Planning ceremonies that honor both traditions\n\n" .
               "Try our **Compatibility Matching Tool** for personalized analysis, or ask me about specific tribes you're interested in!";
    }

    // Check for wedding planning
    if (strpos($message_lower, 'wedding') !== false || strpos($message_lower, 'plan') !== false || strpos($message_lower, 'timeline') !== false) {
        return "I can help you plan your traditional wedding! Here's what I recommend:\n\n" .
               "• **Use our Timeline Planner** to create a personalized wedding timeline\n" .
               "• Book consultations with cultural experts\n" .
               "• Plan ceremonies 3-6 months in advance\n" .
               "• Include key milestones: knocking ceremony, engagement, dowry negotiation, and main ceremony\n\n" .
               "Would you like help with a specific aspect of planning?";
    }

    // Check for greeting
    if (strpos($message_lower, 'hello') !== false || strpos($message_lower, 'hi') !== false || strpos($message_lower, 'hey') !== false) {
        return "Hello! I'm here to help you with African marriage traditions, customs, and wedding planning. What would you like to know?";
    }

    // Check for general region questions
    if (strpos($message_lower, 'region') !== false || strpos($message_lower, 'regions') !== false) {
        return "I can tell you about marriage customs in all five African regions:\n\n" .
               "• **East Africa** - Kenya, Tanzania, Uganda, Rwanda, Ethiopia, etc.\n" .
               "• **West Africa** - Nigeria, Ghana, Senegal, Mali, etc.\n" .
               "• **Southern Africa** - South Africa, Zimbabwe, Botswana, etc.\n" .
               "• **North Africa** - Egypt, Morocco, Algeria, Tunisia, etc.\n" .
               "• **Central Africa** - Cameroon, DRC, Congo, Angola, etc.\n\n" .
               "Try asking: 'Tell me about East African marriage customs' or 'What are the wedding traditions in West Africa?'";
    }
    
    // Default response
    return "Thank you for your question! I can help you with:\n\n" .
           "• **Regional customs** - Ask about marriage customs in East, West, Southern, North, or Central Africa\n" .
           "• **Tribal customs** - Ask about ANY specific tribe by name (e.g., 'Tell me about Dinka', 'What are Igbo customs?', 'Yoruba traditions')\n" .
           "• **Dowry information** - Calculations and requirements for specific tribes\n" .
           "• **Wedding planning** - Timelines and ceremonies\n" .
           "• **Compatibility** - Inter-tribal marriage guidance\n\n" .
           "Try asking:\n" .
           "- 'Tell me about Dinka marriage customs'\n" .
           "- 'What are Igbo wedding traditions?'\n" .
           "- 'Tell me about East African marriage customs'\n" .
           "- 'Yoruba dowry information'";
}

function generateRegionCustomsResponse($region, $db, $message_lower = '') {
    try {
        $query = "SELECT * FROM region_marriage_customs WHERE region = :region LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([':region' => $region]);
        $customs = $stmt->fetch();
        
        if ($customs) {
            // Check what specific aspect the user is asking about
            $response = "## **" . $customs['region'] . " Marriage Customs**\n\n";
            
            // Overview always included
            $response .= "### Overview\n" . $customs['overview'] . "\n\n";
            
            // Check for specific topics
            if (strpos($message_lower, 'pre-marriage') !== false || strpos($message_lower, 'before marriage') !== false || strpos($message_lower, 'courtship') !== false) {
                $response .= "### Pre-Marriage Customs\n" . $customs['pre_marriage_customs'] . "\n\n";
            }
            
            if (strpos($message_lower, 'engagement') !== false || strpos($message_lower, 'dowry') !== false || strpos($message_lower, 'bride price') !== false || strpos($message_lower, 'lobola') !== false || strpos($message_lower, 'mahr') !== false) {
                $response .= "### Engagement Practices\n" . $customs['engagement_practices'] . "\n\n";
                $response .= "### Common Dowry Types\n" . $customs['common_dowry_types'] . "\n\n";
            }
            
            if (strpos($message_lower, 'wedding') !== false || strpos($message_lower, 'ceremony') !== false || strpos($message_lower, 'ceremonies') !== false) {
                $response .= "### Wedding Ceremonies\n" . $customs['wedding_ceremonies'] . "\n\n";
            }
            
            if (strpos($message_lower, 'post-marriage') !== false || strpos($message_lower, 'after marriage') !== false || strpos($message_lower, 'after wedding') !== false) {
                $response .= "### Post-Marriage Customs\n" . $customs['post_marriage_customs'] . "\n\n";
            }
            
            // If no specific topic, provide comprehensive overview
            if (strpos($message_lower, 'pre-marriage') === false && 
                strpos($message_lower, 'engagement') === false && 
                strpos($message_lower, 'wedding') === false && 
                strpos($message_lower, 'post-marriage') === false) {
                
                $response .= "### Pre-Marriage Customs\n" . $customs['pre_marriage_customs'] . "\n\n";
                $response .= "### Engagement Practices\n" . $customs['engagement_practices'] . "\n\n";
                $response .= "### Wedding Ceremonies\n" . $customs['wedding_ceremonies'] . "\n\n";
                $response .= "### Post-Marriage Customs\n" . $customs['post_marriage_customs'] . "\n\n";
                $response .= "### Common Dowry Types\n" . $customs['common_dowry_types'] . "\n\n";
            }
            
            $response .= "### Special Features\n" . $customs['special_features'] . "\n\n";
            $response .= "**Key Countries:** " . $customs['key_countries'] . "\n\n";
            $response .= "Would you like more details about a specific aspect of " . $customs['region'] . " marriage customs?";
            
            return $response;
        }
    } catch (Exception $e) {
        error_log('Error fetching region customs: ' . $e->getMessage());
    }
    
    return "I'd love to tell you about " . $region . " marriage customs! However, I'm having trouble accessing that information right now. " .
           "Please try asking again, or you can browse our website for detailed information about regional customs.";
}

function findTribeInMessage($message_lower, $db) {
    try {
        if (!$db) {
            error_log('Database connection not available in findTribeInMessage');
            return null;
        }
        
        // Get all tribe names from database
        $query = "SELECT name FROM tribes ORDER BY name";
        $stmt = $db->prepare($query);
        
        if (!$stmt) {
            error_log('Failed to prepare query in findTribeInMessage: ' . implode(', ', $db->errorInfo()));
            return null;
        }
        
        $stmt->execute();
        $tribes = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($tribes)) {
            error_log('No tribes found in database');
            return null;
        }
        
        // Check if any tribe name appears in the message
        foreach ($tribes as $tribe_name) {
            $tribe_lower = strtolower(trim($tribe_name));
            
            // Extract base tribe name (remove country in parentheses, e.g., "Yoruba (Nigeria)" -> "Yoruba")
            $tribe_base = preg_replace('/\s*\([^)]*\)/', '', $tribe_lower);
            $tribe_base = trim($tribe_base);
            
            // Skip if too short
            if (strlen($tribe_base) < 3) {
                continue;
            }
            
            // Check for match - prioritize exact base name match
            if (strpos($message_lower, $tribe_base) !== false) {
                // Check for word boundaries to avoid false matches
                // For example, "dinka" should match but not "adinka" 
                $pattern = '/\b' . preg_quote($tribe_base, '/') . '\b/i';
                if (preg_match($pattern, $message_lower)) {
                    return $tribe_name; // Return full name from database
                }
            }
        }
        
        // Also try searching by keywords in common phrases
        // Common phrases that might indicate a tribe
        $tribe_indicators = [
            'tell me about', 'what are', 'tell me', 'about', 'customs', 'traditions', 
            'wedding', 'marriage', 'dowry', 'bride price', 'engagement'
        ];
        
        // Extract potential tribe name from message
        foreach ($tribe_indicators as $indicator) {
            $pos = strpos($message_lower, $indicator);
            if ($pos !== false) {
                // Get the word after the indicator
                $remaining = substr($message_lower, $pos + strlen($indicator));
                $words = preg_split('/\s+/', trim($remaining));
                
                // Check first few words after indicator
                for ($i = 0; $i < min(3, count($words)); $i++) {
                    $word = trim($words[$i], '.,!?;:');
                    if (strlen($word) >= 3) {
                        // Try to find matching tribe
                        $query = "SELECT name FROM tribes WHERE LOWER(name) LIKE :pattern LIMIT 5";
                        $stmt = $db->prepare($query);
                        $stmt->execute([':pattern' => '%' . $word . '%']);
                        $matches = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        
                        if (!empty($matches)) {
                            // Return the best match (exact or closest)
                            foreach ($matches as $match) {
                                if (stripos($match, $word) !== false) {
                                    return $match;
                                }
                            }
                            return $matches[0];
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        error_log('Error finding tribe in message: ' . $e->getMessage());
    }
    
    return null;
}

function generateTribeResponse($tribe_name, $db, $message_lower = '') {
    try {
        if (!$db) {
            error_log('Database connection not available in generateTribeResponse');
            return "I'm sorry, I'm having trouble accessing the database right now. Please try again later.";
        }
        
        if (empty($tribe_name)) {
            error_log('Empty tribe name provided to generateTribeResponse');
            return "I'm sorry, I couldn't identify which tribe you're asking about. Could you please specify?";
        }
        
        // First try exact match
        $query = "SELECT * FROM tribes WHERE name = :tribe_name LIMIT 1";
        $stmt = $db->prepare($query);
        
        if (!$stmt) {
            error_log('Failed to prepare query in generateTribeResponse: ' . implode(', ', $db->errorInfo()));
            return "I'm sorry, I encountered a database error. Please try again.";
        }
        
        $stmt->execute([':tribe_name' => $tribe_name]);
        $tribe = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // If not found, try LIKE search
        if (!$tribe) {
            $query = "SELECT * FROM tribes WHERE LOWER(name) LIKE :tribe_name LIMIT 1";
            $stmt = $db->prepare($query);
            if ($stmt) {
                $stmt->execute([':tribe_name' => '%' . strtolower($tribe_name) . '%']);
                $tribe = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }

        if ($tribe) {
            $customs = json_decode($tribe['customs'], true) ?: [];
            $customs_list = !empty($customs) ? "\n• " . implode("\n• ", $customs) : "Customs information is being updated.";
            
            $response = "## **" . htmlspecialchars($tribe['name']) . " Marriage Customs**\n\n";
            $response .= "**Location:** " . htmlspecialchars($tribe['country']) . " (" . htmlspecialchars($tribe['region']) . ")\n\n";
            
            // Check what specific aspect the user is asking about
            $show_all = true;
            
            if (strpos($message_lower, 'customs') !== false || strpos($message_lower, 'traditions') !== false || strpos($message_lower, 'practices') !== false) {
                $response .= "### Traditional Customs & Practices\n" . $customs_list . "\n\n";
                $show_all = false;
            }
            
            if (strpos($message_lower, 'dowry') !== false || strpos($message_lower, 'bride price') !== false || strpos($message_lower, 'lobola') !== false || strpos($message_lower, 'mahr') !== false) {
                $response .= "### Dowry Information\n";
                $response .= "**Dowry Type:** " . htmlspecialchars($tribe['dowry_type'] ?: 'Varies') . "\n";
                $response .= "**Dowry Details:** " . htmlspecialchars($tribe['dowry_details'] ?: 'Consult with family elders for specific requirements') . "\n\n";
                $show_all = false;
            }
            
            if (strpos($message_lower, 'wedding') !== false || strpos($message_lower, 'ceremony') !== false || strpos($message_lower, 'ceremonies') !== false) {
                $response .= "### Wedding Ceremonies\n";
                if (!empty($customs)) {
                    $wedding_customs = array_filter($customs, function($c) {
                        return stripos($c, 'wedding') !== false || 
                               stripos($c, 'ceremony') !== false ||
                               stripos($c, 'marriage') !== false;
                    });
                    if (!empty($wedding_customs)) {
                        $response .= "\n• " . implode("\n• ", $wedding_customs) . "\n\n";
                    } else {
                        $response .= $customs_list . "\n\n";
                    }
                }
                $show_all = false;
            }
            
            if (strpos($message_lower, 'engagement') !== false || strpos($message_lower, 'proposal') !== false) {
                $response .= "### Engagement Practices\n";
                if (!empty($customs)) {
                    $engagement_customs = array_filter($customs, function($c) {
                        return stripos($c, 'engagement') !== false || 
                               stripos($c, 'proposal') !== false ||
                               stripos($c, 'introduction') !== false ||
                               stripos($c, 'knocking') !== false;
                    });
                    if (!empty($engagement_customs)) {
                        $response .= "\n• " . implode("\n• ", $engagement_customs) . "\n\n";
                    }
                }
                $response .= "**Dowry Type:** " . htmlspecialchars($tribe['dowry_type'] ?: 'Varies') . "\n\n";
                $show_all = false;
            }
            
            // If no specific topic or show_all is true, provide comprehensive information
            if ($show_all) {
                $response .= "### Traditional Customs & Practices\n" . $customs_list . "\n\n";
                $response .= "### Dowry Information\n";
                $response .= "**Dowry Type:** " . htmlspecialchars($tribe['dowry_type'] ?: 'Varies') . "\n";
                $response .= "**Dowry Details:** " . htmlspecialchars($tribe['dowry_details'] ?: 'Consult with family elders for specific requirements') . "\n\n";
            }
            
            $response .= "### Additional Information\n";
            $response .= "The " . htmlspecialchars($tribe['name']) . " people have rich cultural traditions that are deeply valued. ";
            $response .= "For personalized wedding planning and expert guidance on " . htmlspecialchars($tribe['name']) . " customs, ";
            $response .= "consider booking a consultation with one of our cultural experts.\n\n";
            $response .= "Would you like to know more about specific aspects of " . htmlspecialchars($tribe['name']) . " marriage customs, or help planning your wedding?";
            
            return $response;
        } else {
            // Tribe not found - return helpful message
            return "I couldn't find information about \"" . htmlspecialchars($tribe_name) . "\" in our database. " .
                   "You can browse all available tribes on our website, or try asking about a specific tribe like 'Dinka', 'Igbo', 'Yoruba', or 'Zulu'. " .
                   "If you meant a different spelling, please try again!";
        }
    } catch (Exception $e) {
        error_log('Error fetching tribe: ' . $e->getMessage());
        error_log('Stack trace: ' . $e->getTraceAsString());
        return "I'm sorry, I encountered an error while looking up information about " . htmlspecialchars($tribe_name) . ". " .
               "Please try asking again, or browse our website for tribe information.";
    }

    // Fallback - should never reach here
    return "I'd love to tell you about " . htmlspecialchars(ucfirst($tribe_name)) . " traditions! However, I couldn't find that tribe in our database. " .
           "You can browse all available tribes on our website, or try asking about a specific aspect like 'wedding customs' or 'dowry practices'. " .
           "If you meant a different spelling, please try again!";
}

