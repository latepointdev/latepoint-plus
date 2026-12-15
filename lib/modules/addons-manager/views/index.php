<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * Addons Manager Index View
 *
 * @var array      $modules
 * @var array|bool $active_modules
 * @var bool       $beta_enabled
 * @var bool       $pro_features_active
 * @var array      $third_party_feed_urls
 */

$released_modules    = [];
$beta_modules        = [];

foreach ($modules as $id => $module) {
    if (!empty($module['always_on'])) continue;
    if (!empty($module['beta'])) {
        $beta_modules[$id] = $module;
    } else {
        $released_modules[$id] = $module;
    }
}

function lp_render_module_card($id, $module, $is_active, $is_disabled = false, $extra_badge = null)
{
    $has_image = !empty($module['image_url']);
    $classes   = 'addon-box';
    $classes  .= $is_active ? ' status-activated' : ' status-installed';
    ?>
    <div class="<?php echo esc_attr($classes); ?>">
        <?php if (!empty($extra_badge)): ?>
            <div class="addon-label"><span><?php echo esc_html($extra_badge['label']); ?></span></div>
        <?php endif; ?>
        <?php if ($has_image): ?>
            <div class="addon-media" style="background-image:url(<?php echo esc_url($module['image_url']); ?>)"></div>
        <?php endif; ?>
        <h3 class="addon-name"><?php echo esc_html($module['name']); ?></h3>
        <div class="addon-body">
            <div class="addon-desc"><?php echo esc_html($module['description']); ?></div>
            <div class="addon-meta">
                <?php if (!empty($module['version']) && !$is_disabled): ?>
                    <div>v<?php echo esc_html($module['version']); ?></div>
                <?php endif; ?>
                <?php if (!empty($module['requires'])): ?>
                    <div><?php echo esc_html($module['requires']); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="addon-footer">
            <?php if ($is_disabled): ?>
                <input type="hidden" name="active_modules[<?php echo esc_attr($id); ?>]" value="off">
            <?php else: ?>
                <?php echo OsFormHelper::toggler_field("active_modules[{$id}]", __('Active', 'latepoint-plus'), $is_active, false); ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
?>

<div class="latepoint-settings-w os-form-w lp-addons-wrap">

    <?php if (isset($update_available) && $update_available): ?>
        <div class="latepoint-message latepoint-message-warning os-mb-3">
            <strong><?php esc_html_e('Update Available', 'latepoint-plus'); ?></strong>&ensp;
            <?php echo sprintf(esc_html__('LatePoint+ version %s is now available.', 'latepoint-plus'), esc_html($new_version)); ?>
            <a href="<?php echo esc_url($update_url); ?>" class="latepoint-btn latepoint-btn-sm"><?php esc_html_e('Update Now', 'latepoint-plus'); ?></a>
        </div>
    <?php endif; ?>

    <form action="" data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('addons_manager', 'save')); ?>"
          data-os-after-call="latepoint_plus_addons_saved" method="post">
        <?php wp_nonce_field('update_settings'); ?>

        <div class="white-box">
            <div class="white-box-header">
                <div class="os-form-sub-header"><h3><?php esc_html_e('Add-ons', 'latepoint-plus'); ?></h3></div>
            </div>
            <div class="white-box-content">
                <div class="addons-boxes-w">
                    <?php foreach ($released_modules as $id => $module):
                        $requires_pro = (!empty($module['requires']) && $module['requires'] === 'Pro Features');
                        $pro_missing  = ($requires_pro && !$pro_features_active);
                        $is_active    = false;
                        if (!$pro_missing) {
                            if ($active_modules === false) {
                                $is_active = true;
                            } elseif (is_array($active_modules) && !array_key_exists($id, $active_modules) && !empty($module['on_by_default'])) {
                                $is_active = true; // added after the list was last saved
                            } else {
                                $is_active = !empty($active_modules[$id]);
                            }
                        }
                        $badge = $pro_missing
                            ? ['label' => __('Pro Features required', 'latepoint-plus')]
                            : (isset($module['disabled']) ? ['label' => __('Disabled', 'latepoint-plus')] : null);
                        lp_render_module_card($id, $module, $is_active, $pro_missing || !empty($module['disabled']), $badge);
                    endforeach; ?>
                </div>
            </div>
        </div>

        <?php if (!empty($beta_modules)): ?>
            <div class="white-box">
                <div class="white-box-header">
                    <div class="os-form-sub-header">
                        <h3><?php esc_html_e('Beta', 'latepoint-plus'); ?></h3>
                        <div class="os-form-sub-header-actions">
                            <?php echo OsFormHelper::toggler_field(
                                'beta_enabled',
                                __('Enable Beta Modules', 'latepoint-plus'),
                                $beta_enabled,
                                'lp-beta-modules-grid',
                                false
                            ); ?>
                        </div>
                    </div>
                </div>
                <div class="white-box-content" id="lp-beta-modules-grid" <?php echo $beta_enabled ? '' : 'style="display:none;"'; ?>>
                    <div class="addons-boxes-w">
                        <?php foreach ($beta_modules as $id => $module):
                            $requires_pro = (!empty($module['requires']) && $module['requires'] === 'Pro Features');
                            $pro_missing  = ($requires_pro && !$pro_features_active);
                            $is_active    = false;
                            if ($beta_enabled && !$pro_missing) {
                                $is_active = is_array($active_modules) && !empty($active_modules[$id]);
                            }
                            $badge = $pro_missing
                                ? ['label' => __('Pro Features required', 'latepoint-plus')]
                                : ['label' => __('Beta', 'latepoint-plus')];
                            lp_render_module_card($id, $module, $is_active, $pro_missing, $badge);
                        endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="os-form-buttons">
            <?php echo OsFormHelper::button('submit', __('Save Changes', 'latepoint-plus'), 'submit', ['class' => 'latepoint-btn']); ?>
        </div>
    </form>

    <div class="white-box" id="lp-marketplace">
        <div class="white-box-header">
            <div class="os-form-sub-header">
                <h3><?php esc_html_e('3rd Party Marketplace', 'latepoint-plus'); ?></h3>
                <div class="os-form-sub-header-actions">
                    <a href="#" class="latepoint-btn latepoint-btn-sm latepoint-btn-secondary" id="lp-marketplace-refresh">
                        <i class="latepoint-icon latepoint-icon-refresh-cw"></i>
                        <span><?php esc_html_e('Refresh', 'latepoint-plus'); ?></span>
                    </a>
                </div>
            </div>
        </div>
        <div class="white-box-content">
            <p class="os-mb-3"><?php esc_html_e('Add-ons built by independent developers that extend LatePoint+. Buy takes you to the developer\'s site.', 'latepoint-plus'); ?></p>
            <div id="lp-marketplace-loading" class="latepoint-message latepoint-message-subtle"><?php esc_html_e('Fetching add-ons from the marketplace…', 'latepoint-plus'); ?></div>
            <div id="lp-marketplace-error" class="latepoint-message latepoint-message-error" style="display:none;">
                <?php esc_html_e('Could not connect to the marketplace. Please check your connection and try again.', 'latepoint-plus'); ?>
            </div>
            <div id="lp-marketplace-empty" class="latepoint-message latepoint-message-subtle" style="display:none;">
                <?php esc_html_e('No 3rd party add-ons found yet. Check back soon!', 'latepoint-plus'); ?>
            </div>
            <div id="lp-marketplace-grid" class="addons-boxes-w" style="display:none;"></div>
        </div>
    </div>

</div>

<script>
(function ($) {
    'use strict';

    var i18n = <?php echo wp_json_encode([
        'activated' => __('Activated', 'latepoint-plus'),
        'buy'       => __('Buy Now', 'latepoint-plus'),
    ]); ?>;

    window.latepoint_plus_addons_saved = function () {
        setTimeout(function () { location.reload(); }, 1200);
    };

    $('#lp-marketplace-refresh').on('click', function (e) {
        e.preventDefault();
        loadMarketplace();
    });

    function loadMarketplace() {
        $('#lp-marketplace-loading').show();
        $('#lp-marketplace-error, #lp-marketplace-empty').hide();
        $('#lp-marketplace-grid').hide().empty();

        $.ajax({
            url: window.ajaxurl || '/wp-admin/admin-ajax.php',
            type: 'POST',
            data: {
                action: 'latepoint_route_call',
                route_name: <?php echo wp_json_encode(OsRouterHelper::build_route_name('addons_manager', 'get_third_party_addons')); ?>,
                _wpnonce: <?php echo wp_json_encode(wp_create_nonce('os_latepoint_nonce')); ?>
            },
            success: function (res) {
                $('#lp-marketplace-loading').hide();
                if (res && res.addons && res.addons.length > 0) {
                    renderAddons(res.addons);
                } else {
                    $('#lp-marketplace-empty').show();
                }
            },
            error: function () {
                $('#lp-marketplace-loading').hide();
                $('#lp-marketplace-error').show();
            }
        });
    }

    function renderAddons(addons) {
        var $grid = $('#lp-marketplace-grid').empty();

        $.each(addons, function (i, addon) {
            var isActive = !!addon.is_active;
            var $box = $('<div class="addon-box"></div>').addClass(isActive ? 'status-activated' : 'status-installed');

            if (!isActive && addon.badge) {
                $box.append($('<div class="addon-label"></div>').append($('<span></span>').text(addon.badge)));
            }
            if (addon.image_url) {
                $box.append($('<div class="addon-media"></div>').css('background-image', 'url("' + encodeURI(String(addon.image_url)).replace(/"/g, '%22') + '")'));
            }
            $box.append($('<h3 class="addon-name"></h3>').text(addon.title || ''));

            var $body = $('<div class="addon-body"></div>');
            $body.append($('<div class="addon-desc"></div>').text(addon.description || ''));
            if (addon.developer_name) {
                $body.append($('<div class="addon-meta"></div>').append($('<div></div>').text(addon.developer_name)));
            }
            $box.append($body);

            var $footer = $('<div class="addon-footer"></div>');
            if (isActive) {
                $footer.append($('<span class="os-addon-activated-label"></span>')
                    .append('<i class="latepoint-icon latepoint-icon-checkmark"></i>')
                    .append($('<span></span>').text(i18n.activated)));
            } else {
                if (addon.price) {
                    $footer.append($('<span class="addon-price"></span>').text(addon.price));
                }
                var url = String(addon.buy_url || '');
                if (!/^https?:\/\//i.test(url)) { url = '#'; }
                $footer.append($('<a target="_blank" rel="noopener noreferrer" class="os-purchase-addon-btn"></a>')
                    .attr('href', url)
                    .append($('<span></span>').text(i18n.buy)));
            }
            $box.append($footer);
            $grid.append($box);
        });

        $grid.show();
    }

    loadMarketplace();
}(jQuery));
</script>
