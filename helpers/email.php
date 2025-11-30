<?php
/**
 * Email Service Helper
 * 
 * Handles sending emails including receipts, invoices, and notifications
 * Supports both SMTP and PHP mail() fallback
 */

require_once __DIR__ . '/../config/settings.php';
require_once __DIR__ . '/../config/paths.php';

class EmailService {
    private $smtp_host;
    private $smtp_port;
    private $smtp_username;
    private $smtp_password;
    private $smtp_encryption;
    private $from_email;
    private $from_name;
    private $use_smtp = false;
    
    public function __construct() {
        // Load email settings from database
        $this->smtp_host = getSetting('smtp_host', '');
        $this->smtp_port = getSetting('smtp_port', 587);
        $this->smtp_username = getSetting('smtp_username', '');
        $this->smtp_password = getSetting('smtp_password', '');
        $this->smtp_encryption = getSetting('smtp_encryption', 'tls');
        $this->from_email = getSetting('from_email', 'noreply@afromarry.com');
        $this->from_name = getSetting('from_name', 'AfroMarry');
        
        // Check if SMTP is configured
        if (!empty($this->smtp_host) && !empty($this->smtp_username)) {
            $this->use_smtp = true;
        }
    }
    
    /**
     * Send email using SMTP or PHP mail()
     */
    public function sendEmail($to, $subject, $body, $is_html = true, $attachments = []) {
        try {
            if ($this->use_smtp) {
                return $this->sendViaSMTP($to, $subject, $body, $is_html, $attachments);
            } else {
                return $this->sendViaPHP($to, $subject, $body, $is_html);
            }
        } catch (Exception $e) {
            error_log("Email sending failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send email via SMTP using PHPMailer-compatible approach
     */
    private function sendViaSMTP($to, $subject, $body, $is_html = true, $attachments = []) {
        // Check if PHPMailer is available
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            return $this->sendViaPHPMailer($to, $subject, $body, $is_html, $attachments);
        }
        
        // Fallback to basic SMTP using sockets
        $headers = $this->buildHeaders($to, $is_html);
        
        if ($this->smtp_encryption === 'ssl') {
            $host = 'ssl://' . $this->smtp_host;
        } else {
            $host = $this->smtp_host;
        }
        
        $smtp = fsockopen($host, $this->smtp_port, $errno, $errstr, 30);
        
        if (!$smtp) {
            error_log("SMTP connection failed: $errstr ($errno)");
            return $this->sendViaPHP($to, $subject, $body, $is_html);
        }
        
        // For basic SMTP, we'll fall back to PHP mail() if SMTP fails
        fclose($smtp);
        return $this->sendViaPHP($to, $subject, $body, $is_html);
    }
    
    /**
     * Send email via PHPMailer (if available)
     */
    private function sendViaPHPMailer($to, $subject, $body, $is_html = true, $attachments = []) {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        
        try {
            // SMTP configuration
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_username;
            $mail->Password = $this->smtp_password;
            $mail->SMTPSecure = $this->smtp_encryption;
            $mail->Port = $this->smtp_port;
            $mail->CharSet = 'UTF-8';
            
            // Sender
            $mail->setFrom($this->from_email, $this->from_name);
            
            // Recipient
            $mail->addAddress($to);
            
            // Content
            $mail->isHTML($is_html);
            $mail->Subject = $subject;
            $mail->Body = $body;
            
            if (!$is_html) {
                $mail->AltBody = strip_tags($body);
            }
            
            // Attachments
            foreach ($attachments as $attachment) {
                if (isset($attachment['path']) && file_exists($attachment['path'])) {
                    $mail->addAttachment(
                        $attachment['path'],
                        $attachment['name'] ?? basename($attachment['path'])
                    );
                }
            }
            
            return $mail->send();
        } catch (Exception $e) {
            error_log("PHPMailer Error: " . $mail->ErrorInfo);
            return false;
        }
    }
    
    /**
     * Send email via PHP mail() function (fallback)
     */
    private function sendViaPHP($to, $subject, $body, $is_html = true) {
        $headers = $this->buildHeaders($to, $is_html);
        
        if ($is_html) {
            $body = $this->wrapInHTMLTemplate($body);
        }
        
        return mail($to, $subject, $body, $headers);
    }
    
    /**
     * Build email headers
     */
    private function buildHeaders($to, $is_html = true) {
        $headers = [];
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "From: {$this->from_name} <{$this->from_email}>";
        $headers[] = "Reply-To: {$this->from_email}";
        $headers[] = "X-Mailer: PHP/" . phpversion();
        
        if ($is_html) {
            $headers[] = "Content-Type: text/html; charset=UTF-8";
        } else {
            $headers[] = "Content-Type: text/plain; charset=UTF-8";
        }
        
        return implode("\r\n", $headers);
    }
    
    /**
     * Wrap email body in HTML template
     */
    private function wrapInHTMLTemplate($body) {
        $site_name = getSetting('site_name', 'AfroMarry');
        $site_url = 'http://' . $_SERVER['HTTP_HOST'] . BASE_PATH;
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    max-width: 600px;
                    margin: 0 auto;
                    padding: 20px;
                }
                .header {
                    background: linear-gradient(135deg, #8B5CF6, #EC4899);
                    color: white;
                    padding: 30px;
                    text-align: center;
                    border-radius: 10px 10px 0 0;
                }
                .content {
                    background: #f9f9f9;
                    padding: 30px;
                    border-radius: 0 0 10px 10px;
                }
                .footer {
                    text-align: center;
                    margin-top: 20px;
                    padding-top: 20px;
                    border-top: 1px solid #ddd;
                    color: #666;
                    font-size: 12px;
                }
                .button {
                    display: inline-block;
                    padding: 12px 24px;
                    background: linear-gradient(135deg, #8B5CF6, #EC4899);
                    color: white;
                    text-decoration: none;
                    border-radius: 5px;
                    margin: 20px 0;
                }
            </style>
        </head>
        <body>
            <div class='header'>
                <h1>{$site_name}</h1>
            </div>
            <div class='content'>
                {$body}
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " {$site_name}. All rights reserved.</p>
                <p><a href='{$site_url}'>Visit our website</a></p>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * Send order receipt email
     */
    public function sendOrderReceipt($order_id, $user_email, $order_data) {
        $subject = "Order Receipt - Order #{$order_id}";
        
        $items_html = '';
        foreach ($order_data['items'] as $item) {
            $items_html .= "
                <tr>
                    <td>{$item['name']}</td>
                    <td>{$item['quantity']}</td>
                    <td>₵" . number_format($item['price'], 2) . "</td>
                    <td>₵" . number_format($item['total'], 2) . "</td>
                </tr>
            ";
        }
        
        $body = "
            <h2>Thank you for your order!</h2>
            <p>Dear {$order_data['user_name']},</p>
            <p>We've received your order and it's being processed. Below are your order details:</p>
            
            <table style='width:100%; border-collapse: collapse; margin: 20px 0;'>
                <thead>
                    <tr style='background: #8B5CF6; color: white;'>
                        <th style='padding: 10px; text-align: left;'>Product</th>
                        <th style='padding: 10px; text-align: center;'>Quantity</th>
                        <th style='padding: 10px; text-align: right;'>Price</th>
                        <th style='padding: 10px; text-align: right;'>Total</th>
                    </tr>
                </thead>
                <tbody>
                    {$items_html}
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right; font-weight: bold;'>Subtotal:</td>
                        <td style='padding: 10px; text-align: right; font-weight: bold;'>₵" . number_format($order_data['subtotal'], 2) . "</td>
                    </tr>
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right;'>Shipping:</td>
                        <td style='padding: 10px; text-align: right;'>$" . number_format($order_data['shipping'], 2) . "</td>
                    </tr>
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right;'>Tax:</td>
                        <td style='padding: 10px; text-align: right;'>$" . number_format($order_data['tax'], 2) . "</td>
                    </tr>
                    <tr style='background: #f0f0f0;'>
                        <td colspan='3' style='padding: 10px; text-align: right; font-weight: bold; font-size: 1.2em;'>Total:</td>
                        <td style='padding: 10px; text-align: right; font-weight: bold; font-size: 1.2em;'>₵" . number_format($order_data['total'], 2) . "</td>
                    </tr>
                </tfoot>
            </table>
            
            <p><strong>Order Reference:</strong> {$order_data['order_reference']}</p>
            <p><strong>Payment Status:</strong> {$order_data['payment_status']}</p>
            
            " . (!empty($order_data['digital_products']) ? "
            <div style='background: #e3f2fd; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                <h3>Digital Products</h3>
                <p>Your digital products are ready for download:</p>
                <ul>
            " . implode('', array_map(function($product) {
                return "<li><a href='{$product['download_url']}' style='color: #8B5CF6;'>{$product['name']}</a></li>";
            }, $order_data['digital_products'])) . "
                </ul>
            </div>
            " : "") . "
            
            <p>You can track your order status by logging into your account.</p>
            <p><a href='" . base_url('pages/orders.php') . "' class='button'>View My Orders</a></p>
            
            <p>If you have any questions, please don't hesitate to contact us.</p>
            <p>Best regards,<br>The AfroMarry Team</p>
        ";
        
        return $this->sendEmail($user_email, $subject, $body, true);
    }
    
    /**
     * Send invoice email
     */
    public function sendInvoice($invoice_number, $user_email, $invoice_data) {
        $subject = "Invoice #{$invoice_number} - AfroMarry";
        
        $items_html = '';
        foreach ($invoice_data['items'] as $item) {
            $items_html .= "
                <tr>
                    <td>{$item['name']}</td>
                    <td>{$item['quantity']}</td>
                    <td>₵" . number_format($item['price'], 2) . "</td>
                    <td>₵" . number_format($item['total'], 2) . "</td>
                </tr>
            ";
        }
        
        $body = "
            <h2>Invoice #{$invoice_number}</h2>
            <p>Dear {$invoice_data['user_name']},</p>
            <p>Please find attached your invoice for order #{$invoice_data['order_id']}.</p>
            
            <table style='width:100%; border-collapse: collapse; margin: 20px 0;'>
                <thead>
                    <tr style='background: #8B5CF6; color: white;'>
                        <th style='padding: 10px; text-align: left;'>Item</th>
                        <th style='padding: 10px; text-align: center;'>Qty</th>
                        <th style='padding: 10px; text-align: right;'>Price</th>
                        <th style='padding: 10px; text-align: right;'>Total</th>
                    </tr>
                </thead>
                <tbody>
                    {$items_html}
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right; font-weight: bold;'>Subtotal:</td>
                        <td style='padding: 10px; text-align: right; font-weight: bold;'>₵" . number_format($invoice_data['subtotal'], 2) . "</td>
                    </tr>
                    " . ($invoice_data['tax'] > 0 ? "
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right;'>Tax:</td>
                        <td style='padding: 10px; text-align: right;'>₵" . number_format($invoice_data['tax'], 2) . "</td>
                    </tr>
                    " : "") . "
                    " . ($invoice_data['discount'] > 0 ? "
                    <tr>
                        <td colspan='3' style='padding: 10px; text-align: right;'>Discount:</td>
                        <td style='padding: 10px; text-align: right;'>-₵" . number_format($invoice_data['discount'], 2) . "</td>
                    </tr>
                    " : "") . "
                    <tr style='background: #f0f0f0;'>
                        <td colspan='3' style='padding: 10px; text-align: right; font-weight: bold; font-size: 1.2em;'>Total:</td>
                        <td style='padding: 10px; text-align: right; font-weight: bold; font-size: 1.2em;'>₵" . number_format($invoice_data['total'], 2) . "</td>
                    </tr>
                </tfoot>
            </table>
            
            <p><strong>Due Date:</strong> " . date('F j, Y', strtotime($invoice_data['due_date'])) . "</p>
            <p><strong>Status:</strong> {$invoice_data['status']}</p>
            
            <p>Thank you for your business!</p>
            <p>Best regards,<br>The AfroMarry Team</p>
        ";
        
        return $this->sendEmail($user_email, $subject, $body, true);
    }
    
    /**
     * Send payment confirmation email
     */
    public function sendPaymentConfirmation($user_email, $payment_data) {
        $subject = "Payment Confirmation - Order #{$payment_data['order_id']}";
        
        $body = "
            <h2>Payment Confirmed!</h2>
            <p>Dear {$payment_data['user_name']},</p>
            <p>We've successfully received your payment for order #{$payment_data['order_id']}.</p>
            
            <div style='background: #d1fae5; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                <p><strong>Payment Details:</strong></p>
                <p>Amount: <strong>₵" . number_format($payment_data['amount'], 2) . "</strong></p>
                <p>Payment Method: <strong>{$payment_data['payment_method']}</strong></p>
                <p>Transaction Reference: <strong>{$payment_data['reference']}</strong></p>
                <p>Date: <strong>" . date('F j, Y g:i A', strtotime($payment_data['date'])) . "</strong></p>
            </div>
            
            <p>Your order is now being processed and you'll receive an update soon.</p>
            <p><a href='" . base_url('pages/orders.php') . "' class='button'>View My Orders</a></p>
            
            <p>Thank you for shopping with us!</p>
            <p>Best regards,<br>The AfroMarry Team</p>
        ";
        
        return $this->sendEmail($user_email, $subject, $body, true);
    }
    
    /**
     * Send notification email
     */
    public function sendNotification($user_email, $notification_data) {
        $subject = $notification_data['subject'] ?? "Notification from AfroMarry";
        
        $body = "
            <h2>{$notification_data['title']}</h2>
            <p>{$notification_data['message']}</p>
            " . (!empty($notification_data['action_url']) ? "
            <p><a href='{$notification_data['action_url']}' class='button'>{$notification_data['action_text'] ?? 'View Details'}</a></p>
            " : "") . "
        ";
        
        return $this->sendEmail($user_email, $subject, $body, true);
    }
}

/**
 * Helper function to send order receipt
 */
function sendOrderReceiptEmail($order_id, $user_email, $order_data) {
    $emailService = new EmailService();
    return $emailService->sendOrderReceipt($order_id, $user_email, $order_data);
}

/**
 * Helper function to send invoice
 */
function sendInvoiceEmail($invoice_number, $user_email, $invoice_data) {
    $emailService = new EmailService();
    return $emailService->sendInvoice($invoice_number, $user_email, $invoice_data);
}

/**
 * Helper function to send payment confirmation
 */
function sendPaymentConfirmationEmail($user_email, $payment_data) {
    $emailService = new EmailService();
    return $emailService->sendPaymentConfirmation($user_email, $payment_data);
}

/**
 * Helper function to send notification
 */
function sendNotificationEmail($user_email, $notification_data) {
    $emailService = new EmailService();
    return $emailService->sendNotification($user_email, $notification_data);
}

?>

