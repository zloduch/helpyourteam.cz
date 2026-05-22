<?php
/**
 * Template part for displaying access banner in view-only mode.
 *
 * Args:
 *   string $access_message  Text výzvy (HTML escaped + nl2br).
 *   string $shop_url        URL pro CTA tlačítko.
 *
 * @package TipniJinak
 */

if (!defined('ABSPATH')) {
    exit;
}

$access_message = isset($args['access_message']) ? $args['access_message'] : '';
$shop_url = isset($args['shop_url']) ? $args['shop_url'] : home_url('/obchod/');
?>
<div id="access-banner" class="access-banner">
    <div class="access-banner__content">
        <p class="access-banner__text"><?php echo nl2br(esc_html($access_message)); ?></p>
        <a href="<?php echo esc_url($shop_url); ?>" class="btn btn-primary access-banner__cta">
            <?php esc_html_e('Zobrazit produkty', 'tipnijinak'); ?>
        </a>
    </div>
</div>
