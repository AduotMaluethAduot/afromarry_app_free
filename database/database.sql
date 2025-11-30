-- AfroMarry Database Schema
CREATE DATABASE IF NOT EXISTS ecommerce_2025A_aduot_jok;
USE ecommerce_2025A_aduot_jok;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    role ENUM('customer', 'admin') DEFAULT 'customer',
    is_verified BOOLEAN DEFAULT FALSE,
    is_premium BOOLEAN DEFAULT FALSE,
    premium_expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Tribes table
CREATE TABLE tribes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    country VARCHAR(255) NOT NULL,
    region VARCHAR(255) NOT NULL,
    customs TEXT,
    dowry_type VARCHAR(255),
    dowry_details TEXT,
    image VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Products table (digital_product_id foreign key will be added after digital_products table is created)
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT NULL COMMENT 'User who created/owns this product (vendors list for FREE)',
    name VARCHAR(255) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    currency VARCHAR(10) DEFAULT 'GHS',
    category VARCHAR(100) NOT NULL,
    tribe VARCHAR(255),
    image VARCHAR(500),
    description TEXT,
    stock_quantity INT DEFAULT 0,
    platform_commission_rate DECIMAL(5,2) DEFAULT 0.05 COMMENT 'Platform commission rate (5% default)',
    is_digital BOOLEAN DEFAULT FALSE,
    digital_product_id INT NULL,
    is_active BOOLEAN DEFAULT TRUE COMMENT 'Whether product is active and visible to customers',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_is_active (is_active)
);

-- Experts table
CREATE TABLE experts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    tribe VARCHAR(255) NOT NULL,
    specialization TEXT,
    languages TEXT,
    rating DECIMAL(3,2) DEFAULT 0.00,
    hourly_rate DECIMAL(10,2) NOT NULL,
    payment_percentage DECIMAL(5,2) DEFAULT 85.00 COMMENT 'Percentage expert receives (admin keeps 15%)',
    image VARCHAR(500),
    availability VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Cart table
CREATE TABLE cart (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    product_id INT,
    quantity INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Orders table (escrow_id foreign key will be added after escrow_transactions table is created)
CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vendor_id INT NULL COMMENT 'Primary vendor for this order (if single vendor)',
    total_amount DECIMAL(10,2) NOT NULL,
    platform_commission DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Platform commission (5% of marketplace sales)',
    vendor_amount DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Amount paid to vendor (95% of marketplace sales)',
    currency VARCHAR(10) DEFAULT 'GHS',
    status ENUM('pending', 'paid', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
    payment_method VARCHAR(100),
    payment_reference VARCHAR(255),
    payment_verified BOOLEAN DEFAULT FALSE,
    payment_proof VARCHAR(500),
    shipping_address TEXT,
    notes TEXT,
    requires_escrow BOOLEAN DEFAULT FALSE,
    escrow_id INT NULL,
    refund_id INT NULL COMMENT 'Reference to refund if order was refunded',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (vendor_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Order items table
CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    platform_commission DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Platform commission for this item (5%)',
    vendor_amount DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Vendor amount for this item (95%)',
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Expert bookings table
CREATE TABLE expert_bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    expert_id INT NOT NULL,
    booking_date DATETIME NOT NULL,
    consultation_type ENUM('video', 'phone', 'in-person', 'email') DEFAULT 'video',
    contact_email VARCHAR(255) NULL,
    duration_hours INT DEFAULT 1,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'confirmed', 'completed', 'cancelled') DEFAULT 'pending',
    meeting_link VARCHAR(500),
    zoom_meeting_id VARCHAR(255) NULL,
    zoom_meeting_password VARCHAR(100) NULL,
    email_sent BOOLEAN DEFAULT FALSE,
    email_sent_at TIMESTAMP NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (expert_id) REFERENCES experts(id),
    INDEX idx_consultation_type (consultation_type),
    INDEX idx_email_sent (email_sent)
);

-- Expert payments table (tracks admin payments to experts)
CREATE TABLE expert_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expert_id INT NOT NULL,
    booking_ids TEXT COMMENT 'Comma-separated booking IDs included in this payment',
    total_earnings DECIMAL(10,2) NOT NULL COMMENT 'Total amount from bookings',
    payment_percentage DECIMAL(5,2) NOT NULL COMMENT 'Percentage paid to expert',
    expert_amount DECIMAL(10,2) NOT NULL COMMENT 'Amount paid to expert',
    admin_commission DECIMAL(10,2) NOT NULL COMMENT 'Amount kept by admin',
    payment_method VARCHAR(100) COMMENT 'Payment method used',
    payment_reference VARCHAR(255) COMMENT 'Transaction reference',
    payment_date DATE NOT NULL,
    paid_by INT NOT NULL COMMENT 'Admin who made the payment',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (expert_id) REFERENCES experts(id) ON DELETE CASCADE,
    FOREIGN KEY (paid_by) REFERENCES users(id)
);

-- Insert sample data
INSERT INTO tribes (name, country, region, customs, dowry_type, dowry_details, image) VALUES
('Kikuyu', 'Kenya', 'East Africa', '["Ruracio ceremony", "Goat slaughter ritual", "Family negotiations", "Traditional beer sharing"]', 'Livestock & Cash', '10-30 goats, negotiable cash amount based on family status', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410853969_273696b3.webp'),
('Yoruba', 'Nigeria', 'West Africa', '["Knocking ceremony (Ikun Afia)", "Introduction (Mo mi mo e)", "Engagement (Idana)", "Traditional wedding"]', 'Kola Nuts & Money', 'Kola nuts, bitter kola, alligator pepper, cash bride price (negotiable)', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410855685_37193717.webp'),
('Zulu', 'South Africa', 'Southern Africa', '["Lobola negotiation", "Umembeso gift exchange", "Traditional attire ceremony", "Ancestral blessings"]', 'Cattle (Lobola)', '10-20 cattle or equivalent cash (R50,000-R150,000)', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410857432_8d2f5127.webp');

INSERT INTO products (name, price, currency, category, tribe, image, description, stock_quantity) VALUES
('Royal Kente Cloth', 70200.00, 'GHS', 'Fabrics', 'Akan', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410823359_9055dec3.webp', 'Authentic handwoven kente with gold patterns', 50),
('Mudcloth Wedding Fabric', 108000.00, 'GHS', 'Fabrics', 'Bambara', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410825395_3e87fe8f.webp', 'Traditional Mali mudcloth for ceremonies', 30),
('Ankara Print Bundle', 81000.00, 'GHS', 'Fabrics', 'Yoruba', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410827142_73be90d9.webp', 'Vibrant Ankara prints for Aso-Ebi', 100),
('Coral Bead Necklace', 607500.00, 'GHS', 'Jewelry', 'Edo', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410827851_3cbd249f.webp', 'Traditional coral beads for brides', 25),
('Gold Wedding Necklace', 1147500.00, 'GHS', 'Jewelry', 'Ashanti', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410829558_c635f12d.webp', 'Handcrafted gold necklace with cultural motifs', 15),
('Beaded Bridal Set', 337500.00, 'GHS', 'Jewelry', 'Maasai', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410831980_477c4163.webp', 'Colorful Maasai beadwork set', 40),
('Ceremonial Calabash', 47250.00, 'GHS', 'Ceremonial', 'Kikuyu', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410833183_bc7fbf6b.webp', 'Carved calabash for traditional drinks', 60),
('Kola Nut Gift Box', 33750.00, 'GHS', 'Ceremonial', 'Yoruba', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410835299_333d7708.webp', 'Premium kola nuts in decorative box', 80),
('Wedding Gourd Set', 60750.00, 'GHS', 'Ceremonial', 'Zulu', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410837340_ddd1889b.webp', 'Traditional gourds for ceremonies', 35),
('Embroidered Dashiki', 202500.00, 'GHS', 'Attire', 'Hausa', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410844483_d35b6cd7.webp', 'Premium embroidered dashiki for grooms', 45),
('Agbada Royal Set', 472500.00, 'GHS', 'Attire', 'Yoruba', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410846290_2c0eef14.webp', 'Complete agbada with cap and accessories', 20),
('Kaftan Wedding Robe', 378000.00, 'GHS', 'Attire', 'Fulani', 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410848048_94c991d1.webp', 'Elegant kaftan with intricate embroidery', 30);

INSERT INTO experts (name, tribe, specialization, languages, rating, hourly_rate, payment_percentage, image, availability) VALUES
('Chief Okonkwo Nnamdi', 'Igbo', 'Traditional marriage negotiations & Wine carrying ceremony', '["Igbo", "English"]', 4.90, 2025.00, 85.00, 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410848755_66e52423.webp', 'Available this week'),
('Mama Amina Diallo', 'Fulani', 'Fulani wedding customs & Sharo ceremony guidance', '["Fulfulde", "French", "English"]', 5.00, 2025.00, 85.00, 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410850443_d70956c6.webp', 'Available today'),
('Elder Kofi Mensah', 'Akan', 'Akan knocking ceremony & Customary marriage rites', '["Twi", "English"]', 4.80, 2025.00, 85.00, 'https://d64gsuwffb70l.cloudfront.net/68fcfebef8ea68585421298c_1761410852791_409c8a03.webp', 'Available next week');

-- Payment verification table
CREATE TABLE payment_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    payment_method ENUM('mobile_money', 'bank_transfer', 'receipt_upload') NOT NULL,
    payment_reference VARCHAR(255),
    amount DECIMAL(10,2) NOT NULL,
    proof_image VARCHAR(500),
    status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    verified_by INT NULL,
    verification_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    verified_at TIMESTAMP NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (verified_by) REFERENCES users(id)
);

-- Invoices table
CREATE TABLE invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    tax_amount DECIMAL(10,2) DEFAULT 0,
    discount_amount DECIMAL(10,2) DEFAULT 0,
    status ENUM('draft', 'sent', 'paid', 'overdue') DEFAULT 'draft',
    due_date DATE,
    sent_at TIMESTAMP NULL,
    paid_at TIMESTAMP NULL,
    cancellation_reason TEXT COMMENT 'Reason for invoice cancellation',
    cancelled_at TIMESTAMP NULL COMMENT 'When invoice was cancelled',
    cancelled_by INT NULL COMMENT 'Admin who cancelled the invoice',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (cancelled_by) REFERENCES users(id)
);

-- Admin logs table
CREATE TABLE admin_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES users(id)
);

-- Refunds table
CREATE TABLE refunds (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    invoice_id INT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(10) DEFAULT 'GHS',
    reason TEXT,
    status ENUM('pending', 'approved', 'rejected', 'processed') DEFAULT 'pending',
    refund_method VARCHAR(100) COMMENT 'Method used for refund (e.g., original_payment, bank_transfer)',
    refund_reference VARCHAR(255) COMMENT 'Reference number for refund transaction',
    processed_by INT NULL COMMENT 'Admin who processed the refund',
    processed_at TIMESTAMP NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES users(id),
    INDEX idx_order_id (order_id),
    INDEX idx_status (status)
);

-- Legal documents table (Privacy Policy, Terms of Service, etc.)
CREATE TABLE legal_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_type ENUM('privacy_policy', 'terms_of_service', 'refund_policy', 'cookie_policy') NOT NULL,
    title VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    version VARCHAR(50) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    published_at TIMESTAMP NULL,
    published_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (published_by) REFERENCES users(id),
    UNIQUE KEY unique_active_type (document_type, is_active, version),
    INDEX idx_document_type (document_type),
    INDEX idx_is_active (is_active)
);

-- Add foreign key constraint for refund_id in orders table
-- This must be done after refunds table is created
ALTER TABLE orders
ADD CONSTRAINT fk_order_refund FOREIGN KEY (refund_id) REFERENCES refunds(id) ON DELETE SET NULL;

-- Coupons table
CREATE TABLE coupons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) UNIQUE NOT NULL,
    description TEXT,
    discount_type ENUM('percentage', 'fixed') NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL,
    minimum_amount DECIMAL(10,2) DEFAULT 0,
    maximum_discount DECIMAL(10,2) NULL,
    usage_limit INT NULL,
    used_count INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    valid_from TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    valid_until TIMESTAMP NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- User notifications table
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Password resets table (for forgot password functionality)
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_email (email)
);

-- Quiz results table (for tribe discovery quiz)
CREATE TABLE quiz_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    quiz_type ENUM('tribe_discovery', 'compatibility', 'cultural_match') DEFAULT 'tribe_discovery',
    answers JSON NOT NULL COMMENT 'Stores quiz answers as JSON',
    result_tribe_id INT NULL COMMENT 'Recommended tribe based on quiz',
    result_data JSON NULL COMMENT 'Detailed results and recommendations',
    score DECIMAL(5,2) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (result_tribe_id) REFERENCES tribes(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_quiz_type (quiz_type)
);

-- Wedding timelines table (personalized wedding planning)
CREATE TABLE wedding_timelines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    wedding_date DATE NOT NULL,
    tribe_1_id INT NULL COMMENT 'First partner tribe',
    tribe_2_id INT NULL COMMENT 'Second partner tribe (for inter-tribal)',
    timeline_data JSON NOT NULL COMMENT 'Timeline milestones and tasks',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tribe_1_id) REFERENCES tribes(id) ON DELETE SET NULL,
    FOREIGN KEY (tribe_2_id) REFERENCES tribes(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_wedding_date (wedding_date)
);

-- Timeline milestones table
CREATE TABLE timeline_milestones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    timeline_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    due_date DATE NOT NULL,
    completed_at TIMESTAMP NULL,
    is_completed BOOLEAN DEFAULT FALSE,
    category ENUM('ceremony', 'preparation', 'logistics', 'customs', 'dowry', 'other') DEFAULT 'other',
    tribe_id INT NULL COMMENT 'Which tribe this milestone relates to',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (timeline_id) REFERENCES wedding_timelines(id) ON DELETE CASCADE,
    FOREIGN KEY (tribe_id) REFERENCES tribes(id) ON DELETE SET NULL,
    INDEX idx_timeline_id (timeline_id),
    INDEX idx_category (category)
);

-- Chatbot conversations table
CREATE TABLE chatbot_conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'Null for anonymous users',
    session_id VARCHAR(64) NOT NULL COMMENT 'Session identifier for anonymous users',
    message TEXT NOT NULL,
    response TEXT NOT NULL,
    message_type ENUM('user', 'bot', 'system') DEFAULT 'user',
    context JSON NULL COMMENT 'Stores conversation context for AI',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_session_id (session_id)
);

-- Compatibility matches table (AI-driven matching)
CREATE TABLE compatibility_matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tribe_1_id INT NOT NULL,
    tribe_2_id INT NOT NULL,
    compatibility_score DECIMAL(5,2) NOT NULL COMMENT 'Score out of 100',
    dowry_fusion JSON NULL COMMENT 'Combined dowry recommendations',
    recommendations TEXT NULL COMMENT 'AI-generated recommendations',
    challenges JSON NULL COMMENT 'Potential challenges identified',
    solutions JSON NULL COMMENT 'Suggested solutions',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tribe_1_id) REFERENCES tribes(id) ON DELETE CASCADE,
    FOREIGN KEY (tribe_2_id) REFERENCES tribes(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_tribes (tribe_1_id, tribe_2_id)
);

-- User-generated content submissions
CREATE TABLE user_content_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    submission_type ENUM('tribe', 'custom', 'dowry_info', 'story', 'other') NOT NULL,
    title VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    tribe_id INT NULL,
    country VARCHAR(255) NULL,
    region VARCHAR(255) NULL,
    status ENUM('pending', 'approved', 'rejected', 'needs_review') DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    review_notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tribe_id) REFERENCES tribes(id) ON DELETE SET NULL,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_submission_type (submission_type)
);

-- Escrow transactions table
CREATE TABLE escrow_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(10) DEFAULT 'GHS',
    status ENUM('held', 'released', 'refunded', 'disputed') DEFAULT 'held',
    held_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    released_at TIMESTAMP NULL,
    release_reason TEXT NULL,
    dispute_reason TEXT NULL,
    is_high_value BOOLEAN DEFAULT FALSE COMMENT 'True if order exceeds high-value threshold',
    threshold_amount DECIMAL(10,2) DEFAULT 675000.00 COMMENT 'Amount threshold for escrow (in cedis)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order_id (order_id),
    INDEX idx_status (status)
);

-- Digital products table (for e-books/guides)
CREATE TABLE digital_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL COMMENT 'Links to main products table',
    file_path VARCHAR(500) NOT NULL COMMENT 'Path to downloadable file',
    file_size BIGINT NULL COMMENT 'File size in bytes',
    file_type VARCHAR(50) NULL COMMENT 'pdf, epub, etc.',
    download_limit INT DEFAULT 5 COMMENT 'Maximum downloads per purchase',
    download_count INT DEFAULT 0,
    is_instant_delivery BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_product_id (product_id)
);

-- Digital product downloads table
CREATE TABLE digital_product_downloads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    digital_product_id INT NOT NULL,
    user_id INT NOT NULL,
    download_token VARCHAR(64) NOT NULL COMMENT 'Secure token for download',
    download_count INT DEFAULT 0,
    expires_at TIMESTAMP NULL COMMENT 'Token expiration',
    downloaded_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (digital_product_id) REFERENCES digital_products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_order_id (order_id),
    INDEX idx_user_id (user_id),
    INDEX idx_download_token (download_token)
);

-- Zoom meeting credentials (for video consultations)
CREATE TABLE zoom_meetings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    meeting_id VARCHAR(100) NULL COMMENT 'Zoom meeting ID',
    meeting_password VARCHAR(100) NULL,
    join_url VARCHAR(500) NULL,
    start_url VARCHAR(500) NULL,
    zoom_account_email VARCHAR(255) NULL,
    status ENUM('scheduled', 'started', 'finished', 'cancelled') DEFAULT 'scheduled',
    scheduled_at TIMESTAMP NULL,
    started_at TIMESTAMP NULL,
    finished_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES expert_bookings(id) ON DELETE CASCADE,
    INDEX idx_booking_id (booking_id),
    INDEX idx_meeting_id (meeting_id)
);

-- AI translation cache (for OpenAI GPT translations)
CREATE TABLE ai_translations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_text TEXT NOT NULL,
    source_language VARCHAR(10) NOT NULL,
    target_language VARCHAR(10) NOT NULL,
    translated_text TEXT NOT NULL,
    context VARCHAR(100) NULL COMMENT 'tribe_custom, dowry_info, etc.',
    tribe_id INT NULL,
    model_used VARCHAR(50) DEFAULT 'gpt-4',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tribe_id) REFERENCES tribes(id) ON DELETE SET NULL,
    INDEX idx_languages (source_language, target_language),
    INDEX idx_tribe_id (tribe_id)
);

-- Payment method settings (for MTN MoMo and other payment providers)
CREATE TABLE payment_methods (
    id INT AUTO_INCREMENT PRIMARY KEY,
    method_name VARCHAR(100) NOT NULL UNIQUE COMMENT 'mtn_momo, airtel_money, etc.',
    display_name VARCHAR(255) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    api_key VARCHAR(255) NULL COMMENT 'Encrypted API key',
    api_secret VARCHAR(255) NULL COMMENT 'Encrypted API secret',
    merchant_id VARCHAR(255) NULL,
    webhook_url VARCHAR(500) NULL,
    config_json JSON NULL COMMENT 'Additional configuration',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_method_name (method_name),
    INDEX idx_is_active (is_active)
);

-- Add foreign key constraints for escrow and digital products
ALTER TABLE orders 
ADD FOREIGN KEY (escrow_id) REFERENCES escrow_transactions(id) ON DELETE SET NULL;

ALTER TABLE products
ADD FOREIGN KEY (digital_product_id) REFERENCES digital_products(id) ON DELETE SET NULL;

-- Insert default payment methods
INSERT INTO payment_methods (method_name, display_name, is_active) VALUES
('mtn_momo', 'MTN Mobile Money', FALSE),
('airtel_money', 'Airtel Money', FALSE),
('orange_money', 'Orange Money', FALSE),
('paystack', 'Paystack', TRUE),
('flutterwave', 'Flutterwave', TRUE);

-- Vendor payments table (tracks vendor payouts from marketplace sales)
CREATE TABLE vendor_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT NOT NULL,
    order_ids TEXT COMMENT 'Comma-separated order IDs included in this payment',
    total_sales DECIMAL(10,2) NOT NULL COMMENT 'Total sales amount before commission',
    platform_commission DECIMAL(10,2) NOT NULL COMMENT 'Platform commission (5%)',
    vendor_amount DECIMAL(10,2) NOT NULL COMMENT 'Amount paid to vendor (95%)',
    commission_rate DECIMAL(5,2) DEFAULT 5.00 COMMENT 'Platform commission percentage',
    payment_method VARCHAR(100) COMMENT 'Payment method used (bank_transfer, mobile_money, etc.)',
    payment_reference VARCHAR(255) COMMENT 'Payment reference number',
    payment_date DATE NOT NULL,
    paid_by INT NOT NULL COMMENT 'Admin user who processed the payment',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (paid_by) REFERENCES users(id),
    INDEX idx_vendor_id (vendor_id),
    INDEX idx_payment_date (payment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Advertisers table (for ad system - free users see ads, premium users don't)
CREATE TABLE advertisers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255),
    email VARCHAR(255),
    phone VARCHAR(20),
    website VARCHAR(500),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ad campaigns table
CREATE TABLE ad_campaigns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    advertiser_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    budget DECIMAL(10,2) NOT NULL,
    daily_budget DECIMAL(10,2) NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active', 'paused', 'completed', 'cancelled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (advertiser_id) REFERENCES advertisers(id) ON DELETE CASCADE,
    INDEX idx_status (status),
    INDEX idx_dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ad placements table (individual ad units)
CREATE TABLE ad_placements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    type ENUM('banner', 'sidebar', 'inline', 'popup') DEFAULT 'banner',
    image_url VARCHAR(500) NOT NULL,
    link_url VARCHAR(500) NOT NULL,
    price DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Cost per click or impression',
    tribe_targeting JSON NULL COMMENT 'Target specific tribes (JSON array)',
    region_targeting JSON NULL COMMENT 'Target specific regions (JSON array)',
    is_active BOOLEAN DEFAULT TRUE,
    impressions_count INT DEFAULT 0,
    clicks_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (campaign_id) REFERENCES ad_campaigns(id) ON DELETE CASCADE,
    INDEX idx_campaign_id (campaign_id),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ad interactions table (tracks impressions and clicks)
CREATE TABLE ad_interactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'Null for anonymous users',
    ad_placement_id INT NOT NULL,
    interaction_type ENUM('impression', 'click') NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (ad_placement_id) REFERENCES ad_placements(id) ON DELETE CASCADE,
    INDEX idx_ad_placement_id (ad_placement_id),
    INDEX idx_interaction_type (interaction_type),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin login logs table (tracks all admin login attempts for security)
CREATE TABLE admin_login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent TEXT,
    success BOOLEAN NOT NULL,
    failure_reason VARCHAR(255) NULL,
    user_id INT NULL COMMENT 'User ID if login was successful',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_ip_address (ip_address),
    INDEX idx_success (success),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Two-factor authentication table
CREATE TABLE user_2fa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    secret VARCHAR(255) NOT NULL,
    backup_codes JSON NULL COMMENT 'Encrypted backup codes',
    is_enabled BOOLEAN DEFAULT FALSE,
    last_used TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_is_enabled (is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User posts table (for social features)
CREATE TABLE user_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    image_url VARCHAR(500) NULL,
    likes_count INT DEFAULT 0,
    comments_count INT DEFAULT 0,
    is_public BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at),
    INDEX idx_is_public (is_public)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Post comments table
CREATE TABLE post_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    content TEXT NOT NULL,
    likes_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES user_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_post_id (post_id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Post likes table
CREATE TABLE post_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES user_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (post_id, user_id),
    INDEX idx_post_id (post_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comment likes table
CREATE TABLE comment_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    comment_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (comment_id) REFERENCES post_comments(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (comment_id, user_id),
    INDEX idx_comment_id (comment_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cultural content categories table
CREATE TABLE cultural_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    icon VARCHAR(100),
    color VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_is_active (is_active),
    INDEX idx_sort_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cultural content articles table
CREATE TABLE cultural_articles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    excerpt TEXT,
    content LONGTEXT NOT NULL,
    featured_image VARCHAR(500),
    author_id INT NOT NULL,
    views_count INT DEFAULT 0,
    likes_count INT DEFAULT 0,
    is_published BOOLEAN DEFAULT FALSE,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES cultural_categories(id) ON DELETE CASCADE,
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_slug (slug),
    INDEX idx_category_id (category_id),
    INDEX idx_is_published (is_published),
    INDEX idx_published_at (published_at),
    INDEX idx_author_id (author_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Article likes table
CREATE TABLE article_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (article_id) REFERENCES cultural_articles(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (article_id, user_id),
    INDEX idx_article_id (article_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default admin user (PERMANENT CREDENTIALS)
-- Email: admin@afromarry.com
-- Password: admin123
-- These credentials are permanent and should not be changed
INSERT INTO users (full_name, email, password, role, is_verified, is_premium) VALUES
('System Administrator', 'admin@afromarry.com', '$2y$10$dgdJwVyZ7n4PyVfyKWL1vu0lmFUJiBfN9CBWIVLp8MOdIMhtXL5e.', 'admin', TRUE, TRUE);

-- Add foreign key constraints for escrow and digital products
ALTER TABLE orders 
ADD FOREIGN KEY (escrow_id) REFERENCES escrow_transactions(id) ON DELETE SET NULL;

ALTER TABLE products
ADD FOREIGN KEY (digital_product_id) REFERENCES digital_products(id) ON DELETE SET NULL;

-- Settings table for storing application settings
CREATE TABLE settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(255) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_type ENUM('string', 'integer', 'float', 'boolean', 'json') DEFAULT 'string',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_setting_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Region-specific marriage customs table
CREATE TABLE region_marriage_customs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    region VARCHAR(255) NOT NULL UNIQUE,
    overview TEXT NOT NULL COMMENT 'General overview of marriage customs in this region',
    pre_marriage_customs TEXT NOT NULL COMMENT 'Pre-marriage ceremonies and practices',
    engagement_practices TEXT NOT NULL COMMENT 'Engagement and dowry negotiation practices',
    wedding_ceremonies TEXT NOT NULL COMMENT 'Wedding ceremony traditions',
    post_marriage_customs TEXT NOT NULL COMMENT 'Post-wedding customs and expectations',
    common_dowry_types TEXT NOT NULL COMMENT 'Common dowry/bride price practices',
    special_features TEXT COMMENT 'Unique or special features of this region',
    key_countries TEXT NOT NULL COMMENT 'Major countries in this region',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_region (region)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert marriage customs for all five regions
INSERT INTO region_marriage_customs (region, overview, pre_marriage_customs, engagement_practices, wedding_ceremonies, post_marriage_customs, common_dowry_types, special_features, key_countries) VALUES
('East Africa', 
'Marriage in East Africa is deeply rooted in community values, with ceremonies that blend traditional African customs with influences from Arab, Indian, and European cultures. The region is known for elaborate multi-day celebrations, community involvement, and strong emphasis on family approval.',
'Pre-marriage customs in East Africa typically include: Family introductions and clan meetings, traditional courtship practices, compatibility checks by elders, pre-marital counseling sessions, and blessing ceremonies by community elders. In many communities like the Kikuyu and Maasai, there are initiation rites that must be completed before marriage. The Sukuma of Tanzania have dowry negotiations that can last weeks, while the Chagga practice beer offerings to ancestors.',
'Engagement practices vary but commonly include: Formal "knocking on the door" ceremonies (like Kwanjula in Uganda), gift exchanges between families, dowry/bride price negotiations, traditional engagement parties, and exchange of engagement tokens. The Baganda of Uganda practice "Kwanjula" where the groom''s family visits the bride''s family with gifts. The Maasai require cattle transfers, while urban communities blend traditional and modern engagement practices.',
'Wedding ceremonies are typically multi-day events including: Traditional wedding day with cultural attire, religious ceremonies (Christian, Muslim, or traditional), community feasting and celebration, traditional dances and music, gift-giving to the couple, and ancestral blessings. The Kikuyu "Ruracio" involves goat slaughter rituals. Ethiopian weddings can last three days with elaborate processions. The Swahili coast celebrates with henna ceremonies and traditional dances.',
'Post-marriage customs include: Bride wealth completion, incorporation into new family and clan, community recognition ceremonies, traditional support systems for newlyweds, and expectations of starting a family. In many communities, the bride moves to the groom''s family compound. There are often follow-up ceremonies and blessings. The couple is expected to contribute to community activities and maintain family relationships.',
'Common dowry types include: Livestock (cattle, goats, sheep), cash payments (negotiable amounts), traditional goods (beer, honey, cloth), and modern combinations. Amounts vary significantly by tribe, family status, and education level. The Maasai typically require 10-50 cattle. The Kikuyu use goats (10-30) plus cash. Urban areas often use cash equivalents. The Banyankole of Uganda use cattle, while the Baganda combine money, drinks, and cloth.',
'Special features: Strong clan and lineage systems, integration of modern and traditional practices, community-based decision making, elaborate ceremonial attire, traditional music and dance, and influence of religion (Christianity, Islam, traditional beliefs). The region shows great diversity between pastoralist communities (Maasai) and agricultural communities (Kikuyu, Baganda).',
'Kenya, Tanzania, Uganda, Rwanda, Burundi, Ethiopia, Eritrea, Somalia, South Sudan'),

('West Africa',
'West African marriage traditions are among the most elaborate and celebrated in Africa, characterized by colorful ceremonies, extensive gift-giving, and strong cultural identity. The region''s diverse ethnic groups each have unique customs while sharing common themes of family involvement and community celebration.',
'Pre-marriage customs include: Family investigations and background checks, formal introductions between families, traditional courtship with chaperones, compatibility assessments, and blessing from elders. The Yoruba practice "Ikun Afia" (knocking ceremony). The Igbo require family visits and investigations. The Akan have elaborate family meetings. The Fulani practice pastoral marriage customs tied to cattle herding.',
'Engagement practices feature: "Knocking" ceremonies (formal family introduction), gift presentations to the bride''s family, kola nut ceremonies (symbolic in many cultures), traditional engagement parties, and dowry negotiations. The Yoruba "Idana" involves presenting gifts including kola nuts, alligator pepper, and cash. The Igbo "Iku Aka" includes palm wine and other symbolic items. The Hausa practice "Kayan Zance" (gift presentation).',
'Wedding ceremonies are spectacular multi-stage events: Traditional wedding day with vibrant cultural attire, white wedding (church/mosque), separate traditional ceremonies for each family, elaborate gift exchanges, traditional music and drumming, and community-wide celebrations. Yoruba weddings feature "Igbeyawo" with colorful aso-oke attire. Igbo ceremonies include wine carrying and traditional dances. Ghanaian weddings combine traditional rites with modern celebrations. Malian and Senegalese weddings are known for their vibrant music and dance.',
'Post-marriage customs include: Bride wealth completion and verification, incorporation into extended families, traditional naming ceremonies, community integration, and support systems. The couple often participates in family activities and community events. There are traditional expectations around respect for elders and maintaining cultural practices. Many communities have rites for the bride to join her husband''s family.',
'Common dowry types include: Kola nuts and traditional items (symbolic in many cultures), livestock (cattle, goats), cash payments (negotiable), household goods and furniture, and modern combinations. The Yoruba use kola nuts, bitter kola, and cash. The Igbo traditionally used yams and livestock but now often use cash. The Hausa use "Sadaki" (bride price in money or goods). The Akan combine various goods. Amounts vary greatly by tribe, location, and family status.',
'Special features: Extremely colorful and elaborate ceremonies, strong emphasis on extended family, traditional attire (aso-oke, kente, etc.), vibrant music and dance traditions, symbolic use of kola nuts and other items, and blend of traditional and modern practices. West African weddings are community events that can last days or weeks with multiple ceremonies.',
'Nigeria, Ghana, Senegal, Mali, Ivory Coast, Burkina Faso, Niger, Guinea, Sierra Leone, Liberia, Togo, Benin, Gambia'),

('Southern Africa',
'Southern African marriage traditions emphasize respect, negotiation, and community involvement. The region is known for "lobola" (bride price) practices, elaborate ceremonies that honor ancestors, and strong cultural preservation. Marriages are seen as joining two families and communities, not just individuals.',
'Pre-marriage customs include: Family introductions and clan meetings, background investigations ("ukuhlolwa"), compatibility assessments, traditional courtship practices, and elder consultations. The Zulu practice family visits and investigations. The Xhosa have traditional courtship with strict rules. The Shona of Zimbabwe require family approvals. The Ndebele have clan-based discussions. Many communities require proof of readiness (financial, emotional, cultural).',
'Engagement practices center around: Lobola (bride price) negotiations, formal family meetings, gift exchanges ("umembeso"), traditional engagement ceremonies, and setting wedding dates. Lobola negotiations can take months and involve family representatives. The Zulu practice "Ukucela" (asking for the bride) with gifts. The Xhosa have "lobola" negotiations. The Shona practice "Roora" negotiations. Amounts are typically in cattle (10-20) or cash equivalents.',
'Wedding ceremonies blend traditional and modern: Traditional wedding with cultural attire, religious ceremonies, "umembeso" (gift-giving ceremony), ancestral blessing ceremonies, traditional dances (especially Zulu and Xhosa), community feasting, and white wedding (often separate). Zulu weddings feature traditional attire and "umabo" (gift-giving). Xhosa ceremonies include traditional rituals. The Ndebele are known for colorful traditional attire and house paintings. Swazi weddings are elaborate with traditional dances.',
'Post-marriage customs include: Completion of lobola payments, bride''s integration into groom''s family, traditional naming and recognition, community acceptance ceremonies, and ongoing family relationships. The bride often takes on new family responsibilities. There are traditional expectations around respect and cultural practices. Many communities have specific rites for the bride joining the family. The couple is expected to contribute to extended family welfare.',
'Common dowry types include: Cattle ("lobola" - most common), cash equivalents (increasingly common), combination of cattle and cash, traditional goods (blankets, beads), and modern alternatives. Lobola typically ranges from 10-20 cattle (though can be higher). Cash equivalents range from R50,000 to R150,000+ depending on education, status, and region. The Zulu, Xhosa, and Ndebele traditionally use cattle. Urban areas often use cash equivalents. The Shona and Ndebele of Zimbabwe also use cattle.',
'Special features: Strong emphasis on "lobola" (bride price), ancestor veneration in ceremonies, traditional dance and music (especially Zulu and Xhosa), colorful traditional attire, community-wide participation, and blend of traditional and Christian practices. The region maintains strong cultural identity while adapting to modern circumstances. Lobola negotiations are seen as respectful, not transactional.',
'South Africa, Zimbabwe, Botswana, Namibia, Lesotho, Swaziland (Eswatini), Zambia, Malawi, Mozambique'),

('North Africa',
'North African marriage traditions reflect a rich blend of Berber, Arab, Islamic, and Mediterranean influences. Ceremonies are elaborate multi-day affairs with strong emphasis on family honor, traditional rituals, and community celebration. The region shows great diversity between Arab, Berber, and other ethnic communities.',
'Pre-marriage customs include: Family consultations and approvals, background investigations, traditional courtship (often supervised), compatibility assessments, and religious preparations. Berber communities have traditional courtship practices. Arab families conduct thorough background checks. Jewish communities follow traditional matchmaking. European-descended communities blend Mediterranean customs with local practices. Many communities emphasize family honor and reputation.',
'Engagement practices feature: Formal engagement ceremonies, "Mahr" negotiations (Islamic marriage gift), gift exchanges, traditional engagement parties, and setting wedding dates. Arab and Berber communities practice Islamic "Mahr" (dower). The amount varies by region, family status, and religious interpretation. Berber communities often combine Mahr with traditional gifts. Jewish communities practice traditional engagement customs. Some communities have elaborate gift presentations.',
'Wedding ceremonies are multi-day celebrations: Henna night ("Laylat al-Henna") before wedding, traditional wedding day with cultural attire, religious ceremony (Islamic, Jewish, or Christian), elaborate feasting and celebration, traditional music and dance, gift presentations, and community participation. Moroccan weddings can last 3-7 days. Egyptian weddings are elaborate with traditional music. Tunisian weddings blend Arab and Mediterranean customs. Berber weddings feature traditional music and dance. The ceremonies are community events with extensive feasting.',
'Post-marriage customs include: Completion of Mahr payments, bride''s integration into family, traditional support systems, community recognition, and maintaining family honor. The bride often joins the groom''s extended family. There are traditional expectations around respect and cultural practices. Many communities have specific rites for the new bride. The couple is expected to maintain family relationships and community standing.',
'Common dowry types include: Mahr (Islamic dower - money, gold, or property), jewelry (especially gold), cash payments, household goods and furniture, and traditional gifts. Mahr amounts vary significantly by region, family status, and interpretation. It can range from symbolic amounts to substantial sums. Gold jewelry is traditional in many communities. Berber communities often combine Mahr with traditional goods. Amounts are negotiated between families or set by tradition.',
'Special features: Strong Islamic influence in many communities, elaborate multi-day celebrations, henna ceremonies, traditional music and dance, emphasis on family honor, blend of Arab, Berber, and Mediterranean cultures, and vibrant traditional attire. North African weddings are known for their elaborate nature and community involvement. The region shows great diversity between urban and rural, and between different ethnic and religious communities.',
'Egypt, Morocco, Algeria, Tunisia, Libya, Sudan (partially), Western Sahara'),

('Central Africa',
'Central African marriage customs reflect the region''s diverse ethnic groups and cultural influences, including Bantu traditions, Christian practices, and local customs. Ceremonies emphasize family connections, community involvement, and traditional values while adapting to modern circumstances.',
'Pre-marriage customs include: Family consultations and clan meetings, traditional courtship practices, compatibility assessments, elder blessings, and community involvement. Bantu communities have traditional initiation rites. Many communities require family approval. The Ovimbundu practice family selection processes. The Bakongo have matrilineal elements. The Lunda-Chokwe require initiation before marriage. Modern urban areas blend traditional and contemporary practices.',
'Engagement practices involve: Family introductions and negotiations, bride price/dowry discussions, traditional engagement ceremonies, gift exchanges, and setting wedding dates. Negotiations can be lengthy and involve extended families. The Ovimbundu practice livestock transfers. The Bakongo negotiate bride wealth. Many communities use livestock (cattle, goats) as bride wealth. Urban areas increasingly use cash equivalents. Traditional goods and symbolic items are also common.',
'Wedding ceremonies blend traditional and modern: Traditional wedding with cultural elements, religious ceremonies (Christian churches common), community celebrations, traditional music and dance, gift-giving, and feasting. Ceremonies vary by ethnic group and location. Some communities have multi-day celebrations. Others combine traditional rites with church ceremonies. Traditional attire, music, and dance are important. Community participation is central. Urban weddings often blend traditional and modern elements.',
'Post-marriage customs include: Bride wealth completion, integration into new family and clan, community recognition, traditional support systems, and maintaining family relationships. The bride often joins the groom''s family or community. There are traditional expectations around respect and cultural practices. Many communities have specific integration rites. The couple is expected to contribute to family and community welfare.',
'Common dowry types include: Livestock (cattle, goats - most traditional), cash payments (increasingly common), traditional goods (cloth, household items), combination of livestock and cash, and symbolic gifts. Amounts vary by ethnic group, location, and family status. The Ovimbundu and related groups use cattle and goats. The Bakongo use various goods. Urban areas increasingly use cash. Rural areas maintain livestock traditions. Amounts are negotiable based on family circumstances.',
'Special features: Strong Bantu cultural influence, blend of traditional and Christian practices, emphasis on extended family, traditional music and dance, community-based ceremonies, and adaptation to modern circumstances. The region shows diversity between different ethnic groups. Some communities maintain strong traditional practices, while others blend traditional and modern elements. Family and community involvement remain central.',
'Cameroon, Democratic Republic of Congo, Republic of Congo, Central African Republic, Chad, Gabon, Equatorial Guinea, Angola, São Tomé and Príncipe');
