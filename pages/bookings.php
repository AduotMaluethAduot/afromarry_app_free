<?php
require_once '../config/database.php';
require_once '../config/paths.php';

requireAuth();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Fetch user's expert bookings
$query = "SELECT b.id, b.expert_id, e.name as expert_name, b.booking_date, b.status, b.created_at, b.duration_hours, b.total_amount, e.hourly_rate
          FROM expert_bookings b
          JOIN experts e ON e.id = b.expert_id
          WHERE b.user_id = :user_id
          ORDER BY b.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute([':user_id' => $user['id']]);
$bookings = $stmt->fetchAll();

// Get all experts for booking
$query = "SELECT * FROM experts ORDER BY name ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$experts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings - AfroMarry</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .container { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
        .page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; }
        .table { width:100%; border-collapse:collapse; background:#fff; border-radius:12px; overflow:hidden; box-shadow:0 5px 20px rgba(0,0,0,.08); }
        .table th, .table td { padding:1rem; border-bottom:1px solid #e5e7eb; text-align:left; }
        .table th { background:#f9fafb; color:#374151; font-weight:600; }
        .status { padding:.3rem .8rem; border-radius:20px; font-size:.8rem; font-weight:600; }
        .status.pending { background:#fef3c7; color:#92400e; }
        .status.confirmed { background:#d1fae5; color:#065f46; }
        .status.completed { background:#dbeafe; color:#1e40af; }
        .status.cancelled { background:#fee2e2; color:#991b1b; }
        .empty { text-align:center; padding:3rem; color:#6b7280; background:#fff; border-radius:12px; box-shadow:0 5px 20px rgba(0,0,0,.08); }
        .back { text-decoration:none; color:#dc2626; }
    </style>
    </head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <a href="<?php echo base_url('index.php'); ?>">
                    <i class="fas fa-heart"></i>
                    <span>AfroMarry</span>
                </a>
            </div>
            <div class="nav-menu">
                <a href="<?php echo base_url('index.php'); ?>" class="nav-link">Home</a>
                <a href="<?php echo page_url('cart.php'); ?>" class="nav-link">
                    <i class="fas fa-shopping-cart"></i>
                    Cart
                </a>
                <a href="<?php echo auth_url('logout.php'); ?>" class="nav-link">Logout</a>
            </div>
        </div>
    </nav>

    <?php
    // Get premium expiration for sidebar
    $premium_expires = null;
    if ($user['is_premium'] ?? false) {
        $premium_expires = $user['premium_expires_at'] ?? null;
    }
    ?>

    <div class="dashboard-container">
        <?php include 'includes/dashboard-sidebar.php'; ?>
        
        <div class="dashboard-content">
            <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                <div>
                    <h1>Expert Bookings</h1>
                    <p>Browse and book cultural experts, or manage your existing bookings</p>
                </div>
            </div>

            <!-- Browse Experts Section -->
            <div style="background: white; border-radius: 15px; padding: 2rem; margin-bottom: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);">
                <h2 style="margin: 0 0 1.5rem 0; color: #1f2937;">
                    <i class="fas fa-user-tie"></i> Browse Experts
                </h2>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.5rem;" id="experts-grid">
                    <?php foreach ($experts as $expert): 
                        $languages = json_decode($expert['languages'] ?? '[]', true) ?: [];
                        $image = !empty($expert['image']) ? (strpos($expert['image'], 'http') === 0 ? $expert['image'] : base_url($expert['image'])) : '';
                    ?>
                        <div class="expert-card" style="background: #f9fafb; border-radius: 12px; overflow: hidden; transition: transform 0.3s ease; cursor: pointer;" onclick="bookExpert(<?php echo $expert['id']; ?>)">
                            <?php if ($image): ?>
                                <img src="<?php echo htmlspecialchars($image); ?>" alt="<?php echo htmlspecialchars($expert['name']); ?>" 
                                     width="280" height="200"
                                     style="width: 100%; object-fit: cover;"
                                     onerror="this.onerror=null; this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'280\' height=\'200\'%3E%3Crect fill=\'%238B5CF6\' width=\'280\' height=\'200\'/%3E%3Ctext fill=\'white\' font-family=\'Arial\' font-size=\'20\' x=\'50%25\' y=\'50%25\' text-anchor=\'middle\' dominant-baseline=\'middle\'%3E<?php echo urlencode($expert['name']); ?>%3C/text%3E%3C/svg%3E';">
                            <?php else: ?>
                                <div style="width: 100%; height: 200px; background: linear-gradient(135deg, #8B5CF6, #EC4899); display: flex; align-items: center; justify-content: center; color: white; font-size: 3rem;">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                            <?php endif; ?>
                            <div style="padding: 1.5rem;">
                                <h3 style="margin: 0 0 0.5rem 0; color: #1f2937; font-size: 1.2rem;"><?php echo htmlspecialchars($expert['name']); ?></h3>
                                <p style="margin: 0 0 0.5rem 0; color: #8B5CF6; font-weight: 600;"><?php echo htmlspecialchars($expert['tribe']); ?> Expert</p>
                                <p style="margin: 0 0 0.5rem 0; color: #6b7280; font-size: 0.9rem;"><?php echo htmlspecialchars($expert['specialization']); ?></p>
                                <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                                    <div style="color: #fbbf24;">
                                        <?php 
                                        $rating = (float)($expert['rating'] ?? 0);
                                        echo str_repeat('★', floor($rating));
                                        echo str_repeat('☆', 5 - floor($rating));
                                        ?>
                                    </div>
                                    <span style="color: #6b7280; font-size: 0.9rem;"><?php echo number_format($rating, 1); ?>/5</span>
                                </div>
                                <p style="margin: 0 0 1rem 0; color: #8B5CF6; font-weight: 700; font-size: 1.1rem;">₵ <?php echo number_format($expert['hourly_rate'], 0); ?>/hour</p>
                                <button style="width: 100%; padding: 0.75rem; background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
                                    <i class="fas fa-calendar-check"></i> Book Consultation
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- My Bookings Section -->
            <div style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);">
                <h2 style="margin: 0 0 1.5rem 0; color: #1f2937;">
                    <i class="fas fa-calendar-alt"></i> My Bookings
                </h2>
                <?php if (empty($bookings)): ?>
                    <div class="empty">
                        <i class="fas fa-calendar-alt" style="font-size:3rem; color:#d1d5db;"></i>
                        <h3>No bookings yet</h3>
                        <p>Book a consultation with one of our experts above.</p>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>Expert</th>
                                <th>Date</th>
                                <th>Duration</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td>#<?php echo $b['id']; ?></td>
                                    <td><?php echo htmlspecialchars($b['expert_name']); ?></td>
                                    <td><?php echo date('M j, Y', strtotime($b['booking_date'])); ?></td>
                                    <td><?php echo ($b['duration_hours'] ?? 1); ?> hour<?php echo ($b['duration_hours'] ?? 1) > 1 ? 's' : ''; ?></td>
                                    <td>₵ <?php 
                                        // Display amount, recalculating if 0 or missing
                                        $display_amount = floatval($b['total_amount'] ?? 0);
                                        if ($display_amount == 0 || empty($display_amount)) {
                                            // Recalculate from expert hourly_rate (already in query result)
                                            if (!empty($b['hourly_rate']) && !empty($b['duration_hours'])) {
                                                $display_amount = floatval($b['hourly_rate']) * intval($b['duration_hours']);
                                                // Update database if needed (async fix)
                                                if ($display_amount > 0) {
                                                    try {
                                                        $update_stmt = $db->prepare("UPDATE expert_bookings SET total_amount = :amount WHERE id = :id");
                                                        $update_stmt->execute([':amount' => $display_amount, ':id' => $b['id']]);
                                                    } catch (Exception $e) {
                                                        // Silent fail - just display the correct amount
                                                    }
                                                }
                                            }
                                        }
                                        echo number_format($display_amount, 2);
                                    ?></td>
                                    <td><span class="status <?php echo $b['status']; ?>"><?php echo ucfirst($b['status']); ?></span></td>
                                    <td><?php echo date('M j, Y g:i A', strtotime($b['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Expert Booking Modal -->
    <div id="booking-modal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); overflow-y: auto;">
        <div class="modal-content" style="background: white; margin: 5% auto; padding: 2rem; border-radius: 15px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.2); position: relative;">
            <span class="close" onclick="closeBookingModal()" style="position: absolute; right: 1rem; top: 1rem; font-size: 28px; font-weight: bold; color: #aaa; cursor: pointer; z-index: 10;">&times;</span>
            <h2 style="margin-top: 0; margin-bottom: 1.5rem; color: #1f2937;">Book Expert Consultation</h2>
            <form id="booking-form" style="display: block;">
                <input type="hidden" id="booking-expert-id" name="expert_id">
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Expert</label>
                    <input type="text" id="booking-expert-name" readonly style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb;">
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Hourly Rate</label>
                    <input type="text" id="booking-expert-rate" readonly style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb;">
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Booking Date *</label>
                    <input type="date" id="booking-date" name="booking_date" required min="<?php echo date('Y-m-d'); ?>" style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Duration (hours) *</label>
                    <select id="booking-duration" name="duration_hours" required style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                        <option value="1">1 hour</option>
                        <option value="2">2 hours</option>
                        <option value="3">3 hours</option>
                        <option value="4">4 hours</option>
                    </select>
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Consultation Type *</label>
                    <select id="booking-consultation-type" name="consultation_type" required style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                        <option value="video">Video Call (Zoom)</option>
                        <option value="phone">Phone Call</option>
                        <option value="email">Email Consultation</option>
                        <option value="in-person">In-Person (if available)</option>
                    </select>
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Contact Email *</label>
                    <input type="email" id="booking-contact-email" name="contact_email" required 
                           placeholder="your.email@example.com" 
                           value="<?php echo htmlspecialchars(getCurrentUser()['email'] ?? ''); ?>"
                           style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                    <small style="color: #6b7280; font-size: 0.875rem;">We'll send your meeting link and confirmation to this email</small>
                </div>
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #374151;">Special Request (Optional)</label>
                    <textarea id="booking-notes" name="notes" rows="3" placeholder="Any special requests or topics you'd like to discuss..." style="width: 100%; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px; resize: vertical;"></textarea>
                </div>
                <div style="display: flex; gap: 1rem; margin-top: 2rem; padding-top: 1rem; border-top: 1px solid #e5e7eb;">
                    <button type="submit" class="btn-primary" style="flex: 1; padding: 0.875rem 1.5rem; background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 1rem; transition: all 0.3s ease;" onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 10px 25px rgba(139, 92, 246, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                        <i class="fas fa-calendar-check"></i> Confirm Booking
                    </button>
                    <button type="button" onclick="closeBookingModal()" class="btn-secondary" style="flex: 1; padding: 0.875rem 1.5rem; background: #f3f4f6; color: #374151; border: 1px solid #e5e7eb; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 1rem; transition: all 0.3s ease;" onmouseover="this.style.background='#e5e7eb';" onmouseout="this.style.background='#f3f4f6';">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo asset_url('js/config.js'); ?>"></script>
    <script>
        // Store experts data
        window.expertsData = {};
        <?php foreach ($experts as $expert): ?>
        window.expertsData[<?php echo $expert['id']; ?>] = {
            id: <?php echo $expert['id']; ?>,
            name: <?php echo json_encode($expert['name']); ?>,
            tribe: <?php echo json_encode($expert['tribe']); ?>,
            hourlyRate: <?php echo $expert['hourly_rate']; ?>,
            specialization: <?php echo json_encode($expert['specialization']); ?>
        };
        <?php endforeach; ?>

        function bookExpert(expertId) {
            const expert = window.expertsData[expertId];
            if (!expert) {
                alert('Expert not found');
                return;
            }

            document.getElementById('booking-expert-id').value = expert.id;
            document.getElementById('booking-expert-name').value = expert.name + ' - ' + expert.tribe + ' Expert';
            document.getElementById('booking-expert-rate').value = '₵ ' + expert.hourlyRate.toLocaleString() + '/hour';
            document.getElementById('booking-modal').style.display = 'block';
        }

        function closeBookingModal() {
            document.getElementById('booking-modal').style.display = 'none';
        }

        document.getElementById('booking-form').addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            
            // Validate required fields
            const expertId = formData.get('expert_id');
            const bookingDate = formData.get('booking_date');
            const durationHours = formData.get('duration_hours');
            const consultationType = formData.get('consultation_type');
            const contactEmail = formData.get('contact_email');
            
            if (!expertId || !bookingDate || !durationHours || !consultationType || !contactEmail) {
                alert('Please fill in all required fields.');
                return;
            }
            
            const bookingData = {
                expert_id: parseInt(expertId),
                booking_date: bookingDate,
                booking_time: '09:00',
                duration_hours: parseInt(durationHours),
                consultation_type: consultationType || 'video',
                contact_email: contactEmail,
                notes: formData.get('notes') || ''
            };
            
            // Validate email format
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactEmail)) {
                alert('Please enter a valid email address.');
                return;
            }

            // Show loading state
            const submitBtn = e.target.querySelector('button[type="submit"]');
            const originalBtnText = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';

            try {
                const response = await fetch(actionUrl('expert-bookings.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(bookingData)
                });

                // Check if response is OK
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                // Check if response is JSON
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    const text = await response.text();
                    console.error('Non-JSON response:', text);
                    throw new Error('Server returned invalid response. Please check console for details.');
                }

                const data = await response.json();
                
                if (data.success) {
                    alert('Booking confirmed! You will receive a confirmation email shortly.');
                    closeBookingModal();
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Unknown error occurred'));
                }
            } catch (error) {
                console.error('Error booking expert:', error);
                console.error('Booking data sent:', bookingData);
                alert('Error: ' + (error.message || 'Unable to book expert. Please try again.'));
            } finally {
                // Restore button state
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnText;
            }
        });

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('booking-modal');
            if (event.target === modal) {
                closeBookingModal();
            }
        }
    </script>
    
    <?php include 'includes/session-timeout-script.php'; ?>
</body>
</html>

