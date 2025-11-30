<?php
require_once 'BaseController.php';

class ExpertBookingController extends BaseController {
    
    public function index() {
        $this->requireAuth();
        
        try {
            // Get user's expert bookings
            $query = "SELECT eb.*, e.name as expert_name, e.tribe, e.specialization 
                     FROM expert_bookings eb 
                     JOIN experts e ON eb.expert_id = e.id 
                     WHERE eb.user_id = :user_id 
                     ORDER BY eb.booking_date DESC";
            
            $stmt = $this->db->prepare($query);
            $stmt->execute([':user_id' => $this->user['id']]);
            $bookings = $stmt->fetchAll();
            
            $this->sendResponse(true, 'Bookings retrieved successfully', $bookings);
        } catch (Exception $e) {
            $this->sendResponse(false, $e->getMessage(), null, 500);
        }
    }
    
    public function store() {
        // Clear any output buffers first
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        $this->requireAuth();
        
        // Verify user is set
        if (empty($this->user) || empty($this->user['id'])) {
            error_log('Expert booking failed: User not authenticated or user ID missing');
            $this->sendResponse(false, 'Authentication failed. Please login again.', null, 401);
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Log received data for debugging
        error_log('Expert booking data received: ' . json_encode($data));
        error_log('User ID: ' . ($this->user['id'] ?? 'NOT SET'));
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error_msg = 'Invalid JSON data: ' . json_last_error_msg();
            error_log('JSON decode error: ' . $error_msg);
            $this->sendResponse(false, $error_msg, null, 400);
        }
        
        // Check if data is null or empty
        if (empty($data) || !is_array($data)) {
            error_log('Expert booking failed: Empty or invalid data received');
            $this->sendResponse(false, 'Invalid booking data received', null, 400);
        }
        
        try {
            // Validate required fields (booking_time is optional, defaults to 09:00)
            $this->validateRequired($data, ['expert_id', 'booking_date', 'duration_hours', 'consultation_type']);
            
            // Set default booking_time if not provided
            if (empty($data['booking_time'])) {
                $data['booking_time'] = '09:00';
            }
            
            // Check if expert exists
            $query = "SELECT * FROM experts WHERE id = :expert_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute([':expert_id' => $data['expert_id']]);
            $expert = $stmt->fetch();
            
            if (!$expert) {
                $this->sendResponse(false, 'Expert not found', null, 404);
            }
            
            // Calculate total amount
            $total_amount = $expert['hourly_rate'] * $data['duration_hours'];
            
            // Get user email (from user data or provided email)
            $user_email = $this->user['email'] ?? $data['contact_email'] ?? null;
            $consultation_type = $data['consultation_type'] ?? 'video';
            
            // Create booking with consultation_type and email
            // Try with all columns first, fallback if needed
            $booking_inserted = false;
            $booking_id = null;
            
            try {
                $query = "INSERT INTO expert_bookings (user_id, expert_id, booking_date, consultation_type, contact_email, duration_hours, total_amount, status, notes) 
                         VALUES (:user_id, :expert_id, :booking_date, :consultation_type, :contact_email, :duration_hours, :total_amount, :status, :notes)";
                
                $stmt = $this->db->prepare($query);
                $result = $stmt->execute([
                    ':user_id' => $this->user['id'],
                    ':expert_id' => $data['expert_id'],
                    ':booking_date' => $data['booking_date'] . ' ' . ($data['booking_time'] ?? '09:00'),
                    ':consultation_type' => $consultation_type,
                    ':contact_email' => $user_email,
                    ':duration_hours' => $data['duration_hours'],
                    ':total_amount' => $total_amount,
                    ':status' => 'pending',
                    ':notes' => $data['notes'] ?? ''
                ]);
                
                if ($result) {
                    $booking_id = $this->db->lastInsertId();
                    $booking_inserted = true;
                    error_log('Booking created successfully with ID: ' . $booking_id);
                }
            } catch (PDOException $e) {
                error_log('First booking insert failed: ' . $e->getMessage() . ' - Trying fallback...');
                
                // Fallback if columns don't exist yet
                try {
                    $query = "INSERT INTO expert_bookings (user_id, expert_id, booking_date, duration_hours, total_amount, status, notes) 
                             VALUES (:user_id, :expert_id, :booking_date, :duration_hours, :total_amount, :status, :notes)";
                    
                    $stmt = $this->db->prepare($query);
                    $result = $stmt->execute([
                        ':user_id' => $this->user['id'],
                        ':expert_id' => $data['expert_id'],
                        ':booking_date' => $data['booking_date'] . ' ' . ($data['booking_time'] ?? '09:00'),
                        ':duration_hours' => $data['duration_hours'],
                        ':total_amount' => $total_amount,
                        ':status' => 'pending',
                        ':notes' => $data['notes'] ?? ''
                    ]);
                    
                    if ($result) {
                        $booking_id = $this->db->lastInsertId();
                        $booking_inserted = true;
                        error_log('Booking created with fallback query, ID: ' . $booking_id);
                    }
                } catch (PDOException $e2) {
                    error_log('Fallback booking insert also failed: ' . $e2->getMessage());
                    throw new Exception('Failed to create booking: ' . $e2->getMessage());
                }
            }
            
            if (!$booking_inserted || !$booking_id) {
                throw new Exception('Failed to create booking - no booking ID returned');
            }
            
            // Generate meeting link based on consultation type
            $meeting_link = null;
            $zoom_meeting_id = null;
            $zoom_password = null;
            
            if ($consultation_type === 'video' || $consultation_type === 'phone') {
                try {
                    $meeting_data = $this->generateMeetingLink($booking_id, $consultation_type);
                    $meeting_link = $meeting_data['join_url'] ?? $meeting_data['meeting_link'] ?? null;
                    $zoom_meeting_id = $meeting_data['meeting_id'] ?? null;
                    $zoom_password = $meeting_data['password'] ?? null;
                    
                    // Update booking with meeting link
                    try {
                        $update_query = "UPDATE expert_bookings SET meeting_link = :meeting_link, zoom_meeting_id = :zoom_meeting_id, zoom_meeting_password = :zoom_password WHERE id = :booking_id";
                        $update_stmt = $this->db->prepare($update_query);
                        $update_stmt->execute([
                            ':meeting_link' => $meeting_link,
                            ':zoom_meeting_id' => $zoom_meeting_id,
                            ':zoom_password' => $zoom_password,
                            ':booking_id' => $booking_id
                        ]);
                    } catch (PDOException $e) {
                        // Fallback if columns don't exist
                        try {
                            $update_query = "UPDATE expert_bookings SET meeting_link = :meeting_link WHERE id = :booking_id";
                            $update_stmt = $this->db->prepare($update_query);
                            $update_stmt->execute([
                                ':meeting_link' => $meeting_link,
                                ':booking_id' => $booking_id
                            ]);
                        } catch (PDOException $e2) {
                            // Ignore update errors - booking is still created
                            error_log('Warning: Could not update meeting link: ' . $e2->getMessage());
                        }
                    }
                } catch (Exception $e) {
                    // Meeting link generation failed, but booking should still succeed
                    error_log('Warning: Could not generate meeting link: ' . $e->getMessage());
                    // Set a placeholder link
                    $meeting_link = 'https://zoom.us/j/afromarry-' . $booking_id . ' (Please contact support for meeting details)';
                }
            }
            
            // Send confirmation email (don't fail booking if email fails)
            if ($user_email) {
                try {
                    $this->sendBookingConfirmationEmail($booking_id, $user_email, $expert, $data, $meeting_link, $zoom_password);
                } catch (Exception $e) {
                    // Email sending failed, but booking is still created
                    error_log('Warning: Could not send booking confirmation email: ' . $e->getMessage());
                }
            }
            
            $this->sendResponse(true, 'Booking created successfully', [
                'booking_id' => $booking_id,
                'meeting_link' => $meeting_link,
                'consultation_type' => $consultation_type
            ]);
        } catch (Exception $e) {
            $this->sendResponse(false, $e->getMessage(), null, 500);
        }
    }
    
    public function update($id) {
        $this->requireAuth();
        
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'];
        
        try {
            $query = "UPDATE expert_bookings SET status = :status WHERE id = :booking_id AND user_id = :user_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':status' => $status,
                ':booking_id' => $id,
                ':user_id' => $this->user['id']
            ]);
            
            $this->sendResponse(true, 'Booking status updated');
        } catch (Exception $e) {
            $this->sendResponse(false, $e->getMessage(), null, 500);
        }
    }
    
    public function destroy($id) {
        $this->requireAuth();
        
        try {
            $query = "UPDATE expert_bookings SET status = 'cancelled' WHERE id = :booking_id AND user_id = :user_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':booking_id' => $id,
                ':user_id' => $this->user['id']
            ]);
            
            $this->sendResponse(true, 'Booking cancelled');
        } catch (Exception $e) {
            $this->sendResponse(false, $e->getMessage(), null, 500);
        }
    }
    
    private function sendBookingConfirmationEmail($booking_id, $user_email, $expert, $booking_data, $meeting_link = null, $zoom_password = null) {
        try {
            require_once __DIR__ . '/../helpers/email.php';
            
            $subject = 'Expert Consultation Booking Confirmation - AfroMarry';
            
            $booking_date = date('F j, Y \a\t g:i A', strtotime($booking_data['booking_date'] . ' ' . ($booking_data['booking_time'] ?? '09:00')));
            $total_amount = $expert['hourly_rate'] * $booking_data['duration_hours'];
            
            $html_body = "
            <!DOCTYPE html>
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                    .content { background: #f9fafb; padding: 30px; border-radius: 0 0 10px 10px; }
                    .booking-details { background: white; padding: 20px; border-radius: 8px; margin: 20px 0; }
                    .detail-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #e5e7eb; }
                    .detail-row:last-child { border-bottom: none; }
                    .meeting-link { background: #8B5CF6; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; display: inline-block; margin: 20px 0; }
                    .footer { text-align: center; margin-top: 30px; color: #6b7280; font-size: 12px; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>Booking Confirmed!</h1>
                        <p>Your expert consultation has been scheduled</p>
                    </div>
                    <div class='content'>
                        <h2>Booking Details</h2>
                        <div class='booking-details'>
                            <div class='detail-row'>
                                <strong>Expert:</strong>
                                <span>{$expert['name']} ({$expert['tribe']})</span>
                            </div>
                            <div class='detail-row'>
                                <strong>Date & Time:</strong>
                                <span>{$booking_date}</span>
                            </div>
                            <div class='detail-row'>
                                <strong>Duration:</strong>
                                <span>{$booking_data['duration_hours']} hour(s)</span>
                            </div>
                            <div class='detail-row'>
                                <strong>Consultation Type:</strong>
                                <span>" . ucfirst(str_replace('-', ' ', $booking_data['consultation_type'])) . "</span>
                            </div>
                            <div class='detail-row'>
                                <strong>Total Amount:</strong>
                                <span>₵" . number_format($total_amount, 2) . "</span>
                            </div>
                        </div>";
            
            if ($meeting_link && ($booking_data['consultation_type'] === 'video' || $booking_data['consultation_type'] === 'phone')) {
                $html_body .= "
                        <h3>Meeting Link</h3>
                        <p>Join your consultation using the link below:</p>
                        <a href='{$meeting_link}' class='meeting-link'>Join Meeting</a>";
                
                if ($zoom_password) {
                    $html_body .= "<p><strong>Meeting Password:</strong> {$zoom_password}</p>";
                }
            } elseif ($booking_data['consultation_type'] === 'email') {
                $html_body .= "
                        <p>Your expert will contact you via email at your scheduled time.</p>";
            }
            
            if (!empty($booking_data['notes'])) {
                $html_body .= "
                        <h3>Your Notes</h3>
                        <p>" . nl2br(htmlspecialchars($booking_data['notes'])) . "</p>";
            }
            
            $html_body .= "
                        <p>We'll send you a reminder before your consultation.</p>
                        <p>Thank you for choosing AfroMarry!</p>
                    </div>
                    <div class='footer'>
                        <p>AfroMarry - Connecting African Cultural Heritage</p>
                        <p>This is an automated email. Please do not reply.</p>
                    </div>
                </div>
            </body>
            </html>";
            
            // Send email (don't throw exception if it fails)
            try {
                $emailService = new EmailService();
                $emailService->sendEmail($user_email, $subject, $html_body, true);
            } catch (Exception $e) {
                error_log('Email sending failed for booking #' . $booking_id . ': ' . $e->getMessage());
                // Continue even if email fails
            }
            
            // Update email_sent status
            try {
                $query = "UPDATE expert_bookings SET email_sent = TRUE, email_sent_at = NOW() WHERE id = :booking_id";
                $stmt = $this->db->prepare($query);
                $stmt->execute([':booking_id' => $booking_id]);
            } catch (PDOException $e) {
                // Column might not exist, ignore
            }
        } catch (Exception $e) {
            error_log('Error in sendBookingConfirmationEmail: ' . $e->getMessage());
            // Don't throw - booking should still succeed
        }
    }
    
    private function generateMeetingLink($booking_id, $consultation_type = 'video') {
        // Generate Zoom meeting via API (requires Zoom API credentials in config)
        try {
            $zoom_meeting = $this->createZoomMeeting($booking_id);
            
            // Try to save to zoom_meetings table if it exists
            try {
                $query = "INSERT INTO zoom_meetings (booking_id, meeting_id, meeting_password, join_url, start_url, status, scheduled_at) 
                         VALUES (:booking_id, :meeting_id, :meeting_password, :join_url, :start_url, 'scheduled', :scheduled_at)
                         ON DUPLICATE KEY UPDATE 
                         meeting_id = :meeting_id, 
                         meeting_password = :meeting_password, 
                         join_url = :join_url, 
                         start_url = :start_url";
                
                $stmt = $this->db->prepare($query);
                $stmt->execute([
                    ':booking_id' => $booking_id,
                    ':meeting_id' => $zoom_meeting['id'] ?? null,
                    ':meeting_password' => $zoom_meeting['password'] ?? null,
                    ':join_url' => $zoom_meeting['join_url'] ?? null,
                    ':start_url' => $zoom_meeting['start_url'] ?? null,
                    ':scheduled_at' => date('Y-m-d H:i:s')
                ]);
            } catch (PDOException $e) {
                // Table might not exist, continue
            }
            
            return [
                'meeting_id' => $zoom_meeting['id'] ?? null,
                'join_url' => $zoom_meeting['join_url'] ?? "https://zoom.us/j/" . ($zoom_meeting['id'] ?? $booking_id),
                'password' => $zoom_meeting['password'] ?? null,
                'meeting_link' => $zoom_meeting['join_url'] ?? "https://zoom.us/j/" . ($zoom_meeting['id'] ?? $booking_id)
            ];
        } catch (Exception $e) {
            // Fallback to placeholder if Zoom API fails
            error_log('Zoom API error: ' . $e->getMessage());
            return [
                'meeting_id' => 'afromarry-' . $booking_id,
                'join_url' => "https://zoom.us/j/afromarry-" . $booking_id,
                'password' => null,
                'meeting_link' => "https://zoom.us/j/afromarry-" . $booking_id . " (Please contact support for meeting details)"
            ];
        }
    }
    
    private function createZoomMeeting($booking_id) {
        // Zoom API Integration
        // Requires: ZOOM_API_KEY and ZOOM_API_SECRET in config
        $zoom_api_key = getenv('ZOOM_API_KEY') ?? '';
        $zoom_api_secret = getenv('ZOOM_API_SECRET') ?? '';
        
        if (empty($zoom_api_key) || empty($zoom_api_secret)) {
            // Return placeholder if API keys not configured
            return [
                'id' => 'afromarry-' . $booking_id,
                'join_url' => 'https://zoom.us/j/afromarry-' . $booking_id,
                'password' => null,
                'start_url' => null
            ];
        }
        
        // Get booking details for meeting time
        $query = "SELECT booking_date, duration_hours FROM expert_bookings WHERE id = :booking_id";
        $stmt = $this->db->prepare($query);
        $stmt->execute([':booking_id' => $booking_id]);
        $booking = $stmt->fetch();
        
        if (!$booking) {
            throw new Exception('Booking not found');
        }
        
        // Create JWT token for Zoom API
        $token = $this->generateZoomJWT($zoom_api_key, $zoom_api_secret);
        
        // Create Zoom meeting via API
        $meeting_data = [
            'topic' => 'AfroMarry Cultural Consultation',
            'type' => 2, // Scheduled meeting
            'start_time' => date('Y-m-d\TH:i:s', strtotime($booking['booking_date'])),
            'duration' => (int)($booking['duration_hours'] * 60), // Convert hours to minutes
            'timezone' => 'Africa/Lagos',
            'settings' => [
                'host_video' => true,
                'participant_video' => true,
                'join_before_host' => false,
                'waiting_room' => true
            ]
        ];
        
        $ch = curl_init('https://api.zoom.us/v2/users/me/meetings');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($meeting_data));
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 201) {
            $meeting = json_decode($response, true);
            return [
                'id' => $meeting['id'],
                'join_url' => $meeting['join_url'],
                'password' => $meeting['password'],
                'start_url' => $meeting['start_url']
            ];
        } else {
            throw new Exception('Failed to create Zoom meeting: ' . $response);
        }
    }
    
    private function generateZoomJWT($api_key, $api_secret) {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'iss' => $api_key,
            'exp' => time() + 3600
        ];
        
        $header_encoded = $this->base64url_encode(json_encode($header));
        $payload_encoded = $this->base64url_encode(json_encode($payload));
        $signature = $this->base64url_encode(hash_hmac('sha256', $header_encoded . '.' . $payload_encoded, $api_secret, true));
        
        return $header_encoded . '.' . $payload_encoded . '.' . $signature;
    }
    
    // Helper function for base64url encoding
    private function base64url_encode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
?>
