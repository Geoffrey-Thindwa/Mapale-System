<?php
/**
 * Alert display component
 * Renders flash messages from session
 * Include this in the main content area of pages
 */

$alert = getAlert();
if ($alert):
?>
<div class="alert alert-<?= e($alert['type']) ?>" id="alert-message">
    <div class="alert-content">
        <span><?= e($alert['message']) ?></span>
        <button class="alert-close" type="button" onclick="this.parentElement.parentElement.style.display='none';">&times;</button>
    </div>
</div>
<?php endif;
