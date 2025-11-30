<?php
/**
 * Session Timeout Script Include
 * Include this in all customer dashboard pages to enable session timeout warnings
 * Make sure this is included AFTER config.js is loaded
 */
if (isLoggedIn() && !isAdmin()): ?>
<script src="<?php echo asset_url('js/session-timeout.js'); ?>"></script>
<?php endif; ?>

