/**
 * Session Timeout Warning and Management
 * Warns users before session expires and handles automatic logout
 */

(function() {
    'use strict';
    
    // Session timeout in milliseconds (30 minutes = 1800000ms)
    const SESSION_TIMEOUT = 1800000; // 30 minutes
    const WARNING_TIME = 60000; // Show warning 1 minute before timeout
    const CHECK_INTERVAL = 30000; // Check every 30 seconds
    
    let warningShown = false;
    let lastActivity = Date.now();
    let warningModal = null;
    
    /**
     * Update last activity timestamp
     */
    function updateActivity() {
        lastActivity = Date.now();
        warningShown = false;
        
        // Send activity ping to server (wait for config.js to load)
        if (typeof window.actionUrl !== 'undefined' && navigator.sendBeacon) {
            try {
                navigator.sendBeacon(window.actionUrl('session-activity.php'));
            } catch(e) {
                // Silent fail - session timeout will still work without server ping
            }
        }
    }
    
    /**
     * Check if session is about to expire
     */
    function checkSessionTimeout() {
        const elapsed = Date.now() - lastActivity;
        const remaining = SESSION_TIMEOUT - elapsed;
        
        if (remaining <= 0) {
            // Session expired - logout
            logoutDueToTimeout();
            return;
        }
        
        if (remaining <= WARNING_TIME && !warningShown) {
            // Show warning
            showTimeoutWarning(remaining);
            warningShown = true;
        }
    }
    
    /**
     * Show timeout warning modal
     */
    function showTimeoutWarning(remainingMs) {
        const minutes = Math.ceil(remainingMs / 60000);
        
        // Remove existing modal if any
        const existing = document.getElementById('session-timeout-warning');
        if (existing) {
            existing.remove();
        }
        
        // Create modal
        warningModal = document.createElement('div');
        warningModal.id = 'session-timeout-warning';
        warningModal.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        `;
        
        warningModal.innerHTML = `
            <div style="background: white; border-radius: 12px; padding: 2rem; max-width: 400px; width: 90%; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
                <div style="text-align: center; margin-bottom: 1.5rem;">
                    <i class="fas fa-clock" style="font-size: 3rem; color: #f59e0b; margin-bottom: 1rem;"></i>
                    <h3 style="margin: 0 0 0.5rem 0; color: #1f2937;">Session About to Expire</h3>
                    <p style="color: #6b7280; margin: 0;">Your session will expire in <strong>${minutes} minute${minutes !== 1 ? 's' : ''}</strong> due to inactivity.</p>
                </div>
                <div style="display: flex; gap: 1rem;">
                    <button onclick="extendSession()" 
                            style="flex: 1; padding: 0.75rem; background: linear-gradient(135deg, #8B5CF6, #EC4899); 
                                   color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
                        <i class="fas fa-sync"></i> Stay Logged In
                    </button>
                    <button onclick="logoutNow()" 
                            style="flex: 1; padding: 0.75rem; background: #e5e7eb; 
                                   color: #374151; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
                        Logout Now
                    </button>
                </div>
            </div>
        `;
        
        document.body.appendChild(warningModal);
        
        // Auto-logout when time expires
        setTimeout(() => {
            if (warningModal && warningModal.parentNode) {
                logoutDueToTimeout();
            }
        }, remainingMs);
    }
    
    /**
     * Extend session
     */
    window.extendSession = function() {
        updateActivity();
        
        if (warningModal) {
            warningModal.remove();
            warningModal = null;
        }
        
        // Show confirmation
        if (typeof showMessage === 'function') {
            showMessage('Session extended. You will remain logged in.', 'success');
        }
    };
    
    /**
     * Logout immediately
     */
    window.logoutNow = function() {
        const logoutUrl = (typeof window.authUrl !== 'undefined') ? window.authUrl('logout.php') : 
                         ((typeof window.BASE_PATH !== 'undefined') ? window.BASE_PATH + '/auth/logout.php' : '/auth/logout.php');
        window.location.href = logoutUrl;
    };
    
    /**
     * Logout due to timeout
     */
    function logoutDueToTimeout() {
        if (warningModal) {
            warningModal.remove();
        }
        
        // Redirect to login with timeout message
        const loginUrl = (typeof window.authUrl !== 'undefined') ? window.authUrl('login.php?timeout=1') : 
                        ((typeof window.BASE_PATH !== 'undefined') ? window.BASE_PATH + '/auth/login.php?timeout=1' : '/auth/login.php?timeout=1');
        window.location.href = loginUrl;
    }
    
    /**
     * Track user activity
     */
    const activityEvents = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'];
    activityEvents.forEach(event => {
        document.addEventListener(event, updateActivity, true);
    });
    
    // Start checking session timeout
    setInterval(checkSessionTimeout, CHECK_INTERVAL);
    
    // Initial check
    setTimeout(checkSessionTimeout, 1000);
    
    // Add CSS animation
    if (!document.getElementById('session-timeout-styles')) {
        const style = document.createElement('style');
        style.id = 'session-timeout-styles';
        style.textContent = `
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
        `;
        document.head.appendChild(style);
    }
})();

