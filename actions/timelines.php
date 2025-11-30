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

// Ensure we always send clean JSON even on fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        // Clear all output
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        // Send clean JSON error
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Internal server error'
        ], JSON_UNESCAPED_UNICODE);
    }
});

try {
    // Set JSON header immediately
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    require_once '../config/database.php';
    require_once '../controllers/BaseController.php';

    class TimelineController extends BaseController {
        
        public function store() {
            $this->requireAuth();
            
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->sendResponse(false, 'Invalid JSON data: ' . json_last_error_msg(), null, 400);
            }
            
            try {
                $this->validateRequired($data, ['title', 'wedding_date']);
                
                // Check if adding milestone
                if (isset($data['action']) && $data['action'] === 'add_milestone') {
                    return $this->addMilestone($data);
                }
                
                $query = "INSERT INTO wedding_timelines (user_id, title, wedding_date, tribe_1_id, tribe_2_id, timeline_data) 
                         VALUES (:user_id, :title, :wedding_date, :tribe_1_id, :tribe_2_id, :timeline_data)";
                
                $stmt = $this->db->prepare($query);
                $stmt->execute([
                    ':user_id' => $this->user['id'],
                    ':title' => $data['title'],
                    ':wedding_date' => $data['wedding_date'],
                    ':tribe_1_id' => !empty($data['tribe_1_id']) ? $data['tribe_1_id'] : null,
                    ':tribe_2_id' => !empty($data['tribe_2_id']) ? $data['tribe_2_id'] : null,
                    ':timeline_data' => json_encode(['milestones' => []])
                ]);
                
                $timeline_id = $this->db->lastInsertId();
                
                $this->sendResponse(true, 'Timeline created successfully', [
                    'timeline_id' => $timeline_id
                ]);
            } catch (Exception $e) {
                error_log('Timeline store error: ' . $e->getMessage());
                $this->sendResponse(false, $e->getMessage(), null, 500);
            }
        }
        
        private function addMilestone($data) {
            $this->validateRequired($data, ['timeline_id', 'title', 'due_date']);
            
            $query = "INSERT INTO timeline_milestones (timeline_id, title, description, due_date, category, tribe_id) 
                     VALUES (:timeline_id, :title, :description, :due_date, :category, :tribe_id)";
            
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':timeline_id' => $data['timeline_id'],
                ':title' => $data['title'],
                ':description' => $data['description'] ?? null,
                ':due_date' => $data['due_date'],
                ':category' => $data['category'] ?? 'other',
                ':tribe_id' => $data['tribe_id'] ?? null
            ]);
            
            $this->sendResponse(true, 'Milestone added successfully');
        }
        
        public function update() {
            $this->requireAuth();
            
            $data = json_decode(file_get_contents('php://input'), true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->sendResponse(false, 'Invalid JSON data: ' . json_last_error_msg(), null, 400);
            }
            
            try {
                if (isset($data['action']) && $data['action'] === 'toggle_milestone') {
                    $query = "UPDATE timeline_milestones 
                             SET is_completed = :is_completed, completed_at = :completed_at
                             WHERE id = :milestone_id";
                    
                    $stmt = $this->db->prepare($query);
                    $stmt->execute([
                        ':milestone_id' => $data['milestone_id'],
                        ':is_completed' => $data['is_completed'] ? 1 : 0,
                        ':completed_at' => $data['is_completed'] ? date('Y-m-d H:i:s') : null
                    ]);
                    
                    $this->sendResponse(true, 'Milestone updated successfully');
                } elseif (isset($data['action']) && $data['action'] === 'update_timeline') {
                    $query = "UPDATE wedding_timelines 
                             SET title = :title
                             WHERE id = :timeline_id AND user_id = :user_id";
                    
                    $stmt = $this->db->prepare($query);
                    $stmt->execute([
                        ':timeline_id' => $data['timeline_id'],
                        ':title' => $data['title'],
                        ':user_id' => $this->user['id']
                    ]);
                    
                    $this->sendResponse(true, 'Timeline updated successfully');
                } else {
                    throw new Exception('Invalid action');
                }
            } catch (Exception $e) {
                error_log('Timeline update error: ' . $e->getMessage());
                $this->sendResponse(false, $e->getMessage(), null, 500);
            }
        }
        
        public function index() {
            $this->requireAuth();
            
            try {
                $query = "SELECT wt.*, t1.name as tribe1_name, t2.name as tribe2_name 
                         FROM wedding_timelines wt
                         LEFT JOIN tribes t1 ON wt.tribe_1_id = t1.id
                         LEFT JOIN tribes t2 ON wt.tribe_2_id = t2.id
                         WHERE wt.user_id = :user_id AND wt.is_active = TRUE
                         ORDER BY wt.wedding_date ASC";
                
                $stmt = $this->db->prepare($query);
                $stmt->execute([':user_id' => $this->user['id']]);
                $timelines = $stmt->fetchAll();
                
                // Get milestones for each timeline
                foreach ($timelines as &$timeline) {
                    $milestoneQuery = "SELECT * FROM timeline_milestones WHERE timeline_id = :timeline_id ORDER BY due_date ASC";
                    $milestoneStmt = $this->db->prepare($milestoneQuery);
                    $milestoneStmt->execute([':timeline_id' => $timeline['id']]);
                    $timeline['milestones'] = $milestoneStmt->fetchAll();
                }
                
                $this->sendResponse(true, 'Timelines retrieved successfully', $timelines);
            } catch (Exception $e) {
                error_log('Timeline index error: ' . $e->getMessage());
                $this->sendResponse(false, $e->getMessage(), null, 500);
            }
        }
    }

    // Clear any buffered output before calling controller
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    // Handle request
    $controller = new TimelineController();
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'POST') {
        $controller->store();
    } elseif ($method === 'GET') {
        $controller->index();
    } elseif ($method === 'PUT') {
        $controller->update();
    } else {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    // Clear ALL output buffers
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Log the error
    error_log('Timeline exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    
    // Send clean JSON response
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Error $e) {
    // Clear ALL output buffers
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Log the fatal error
    error_log('Timeline fatal error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    
    // Send clean JSON response
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Fatal error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
