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
    $has_image   = !empty($module['image_url']);
    $image_style = $has_image
        ? 'background-image:url(' . esc_url($module['image_url']) . ');background-size:cover;background-position:center;'
        : '';

    $card_classes = 'lp-module-card';
    if ($is_active)   $card_classes .= ' is-active';
    if ($is_disabled) $card_classes .= ' is-disabled';
    ?>
    <div class="<?php echo esc_attr($card_classes); ?>">
        <div class="lp-module-card-header<?php echo $has_image ? ' has-image' : ''; ?>" style="<?php echo $image_style; ?>">
            <?php if (!$has_image): ?>
                <span class="lp-module-header-label"><?php echo esc_html($module['name']); ?></span>
            <?php endif; ?>
        </div>
        <div class="lp-module-card-body">
            <div class="lp-module-title-row">
                <?php if (!empty($module['icon'])): ?>
                    <i class="<?php echo esc_attr($module['icon']); ?> lp-module-icon"></i>
                <?php endif; ?>
                <span class="lp-module-name"><?php echo esc_html($module['name']); ?></span>
            </div>
            <p class="lp-module-desc"><?php echo esc_html($module['description']); ?></p>
        </div>
        <div class="lp-module-card-footer">
            <div class="lp-module-badges">
                <?php if (!empty($extra_badge)): ?>
                    <span class="lp-badge lp-badge-<?php echo esc_attr($extra_badge['color']); ?>"><?php echo esc_html($extra_badge['label']); ?></span>
                <?php endif; ?>
                <?php if (!empty($module['version']) && !$is_disabled): ?>
                    <span class="lp-badge lp-badge-grey">v<?php echo esc_html($module['version']); ?></span>
                <?php endif; ?>
                <?php if (!empty($module['requires'])): ?>
                    <span class="lp-badge lp-badge-teal"><?php echo esc_html($module['requires']); ?></span>
                <?php endif; ?>
            </div>
            <div class="lp-module-toggle">
                <?php if ($is_disabled): ?>
                    <input type="hidden" name="active_modules[<?php echo esc_attr($id); ?>]" value="off">
                <?php else: ?>
                    <?php echo OsFormHelper::toggler_field("active_modules[{$id}]", '', $is_active, false); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
?>

<div class="latepoint-settings-w os-form-w lp-addons-wrap">

    <!-- ── TAB NAV ── -->
    <div class="lp-tab-nav">
        <button type="button" class="lp-tab-btn is-active" data-tab="our-addons">
            <i class="latepoint-icon latepoint-icon-package"></i>
            <?php esc_html_e('Addons', 'latepoint-plus'); ?>
        </button>
        <button type="button" class="lp-tab-btn" data-tab="third-party">
            <i class="latepoint-icon latepoint-icon-globe"></i>
            <?php esc_html_e('3rd Party', 'latepoint-plus'); ?>
            <span class="lp-tab-badge"><?php esc_html_e('Marketplace', 'latepoint-plus'); ?></span>
        </button>
    </div>

    <!-- ══════════════════════════════════════
         TAB: OUR ADDONS
    ══════════════════════════════════════ -->
    <div class="lp-tab-panel is-active" id="lp-tab-our-addons">
        <form action="" data-os-action="<?php echo OsRouterHelper::build_route_name('addons_manager', 'save'); ?>"
              data-os-after-call="latepoint_plus_addons_saved" method="post">

            <?php wp_nonce_field('update_settings'); ?>

            <?php if (isset($update_available) && $update_available): ?>
                <div class="latepoint-message latepoint-message-warning os-mb-4">
                    <strong><?php esc_html_e('Update Available', 'latepoint-plus'); ?></strong>&ensp;
                    <?php echo sprintf(esc_html__('LatePoint+ version %s is now available.', 'latepoint-plus'), esc_html($new_version)); ?>
                    <a href="<?php echo esc_url($update_url); ?>" class="latepoint-btn latepoint-btn-sm latepoint-btn-white" style="margin-left:10px;">
                        <?php esc_html_e('Update Now', 'latepoint-plus'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php // --- LIVE MODULES --- ?>
            <div class="lp-section">
                <div class="lp-section-head">
                    <h4 class="lp-section-title">
                        <i class="latepoint-icon latepoint-icon-check-circle"></i>
                        <?php esc_html_e('Live', 'latepoint-plus'); ?>
                    </h4>
                </div>
                <div class="lp-modules-grid">
                    <?php foreach ($released_modules as $id => $module):
                        $requires_pro = (!empty($module['requires']) && $module['requires'] === 'Pro Features');
                        $pro_missing  = ($requires_pro && !$pro_features_active);
                        $is_active    = false;
                        if (!$pro_missing) {
                            $is_active = $active_modules === false ? true : !empty($active_modules[$id]);
                        }
                        $badge = $pro_missing ? ['label' => 'PRO REQUIRED', 'color' => 'red'] : (isset($module['disabled']) ? ['label' => 'DISABLED', 'color' => 'red'] : null);
                        lp_render_module_card($id, $module, $is_active, $pro_missing || !empty($module['disabled']), $badge);
                    endforeach; ?>
                </div>
            </div>

            <?php // --- BETA MODULES --- ?>
            <?php if (!empty($beta_modules)): ?>
                <div class="lp-section">
                    <div class="lp-section-head">
                        <h4 class="lp-section-title lp-section-title-beta">
                            <i class="latepoint-icon latepoint-icon-zap"></i>
                            <?php esc_html_e('Beta', 'latepoint-plus'); ?>
                        </h4>
                        <div class="lp-section-action">
                            <?php echo OsFormHelper::toggler_field(
                                'beta_enabled',
                                __('Enable Beta Modules', 'latepoint-plus'),
                                $beta_enabled,
                                'lp-beta-modules-grid',
                                false
                            ); ?>
                        </div>
                    </div>
                    <div class="lp-modules-grid" id="lp-beta-modules-grid" <?php echo $beta_enabled ? '' : 'style="display:none;"'; ?>>
                        <?php foreach ($beta_modules as $id => $module):
                            $requires_pro = (!empty($module['requires']) && $module['requires'] === 'Pro Features');
                            $pro_missing  = ($requires_pro && !$pro_features_active);
                            $is_active    = false;
                            if ($beta_enabled && !$pro_missing) {
                                $is_active = is_array($active_modules) && !empty($active_modules[$id]);
                            }
                            $badge = $pro_missing ? ['label' => 'PRO REQUIRED', 'color' => 'red'] : ['label' => 'BETA', 'color' => 'orange'];
                            lp_render_module_card($id, $module, $is_active, $pro_missing, $badge);
                        endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="os-form-buttons os-mt-4">
                <?php echo OsFormHelper::button('submit', __('Save Changes', 'latepoint-plus'), 'submit', ['class' => 'latepoint-btn latepoint-btn-primary']); ?>
            </div>

        </form>
    </div><!-- /lp-tab-our-addons -->


    <!-- ══════════════════════════════════════
         TAB: 3RD PARTY MARKETPLACE
    ══════════════════════════════════════ -->
    <div class="lp-tab-panel" id="lp-tab-third-party">

        <div class="lp-marketplace-header">
            <div class="lp-marketplace-header-copy">
                <h3><?php esc_html_e('3rd Party Marketplace', 'latepoint-plus'); ?></h3>
                <p><?php esc_html_e('Discover add-ons built by independent developers that extend LatePoint+. Click "Buy" to visit the developer\'s site.', 'latepoint-plus'); ?></p>
            </div>
            <div class="lp-marketplace-header-actions">
                <button type="button" class="latepoint-btn latepoint-btn-sm latepoint-btn-white" id="lp-marketplace-refresh">
                    <i class="latepoint-icon latepoint-icon-refresh-cw"></i>
                    <?php esc_html_e('Refresh', 'latepoint-plus'); ?>
                </button>
            </div>
        </div>

        <!-- Loading state -->
        <div id="lp-marketplace-loading" class="lp-marketplace-loading">
            <div class="lp-marketplace-spinner"></div>
            <p><?php esc_html_e('Fetching add-ons from marketplace…', 'latepoint-plus'); ?></p>
        </div>

        <!-- Error state -->
        <div id="lp-marketplace-error" class="lp-marketplace-error" style="display:none;">
            <i class="latepoint-icon latepoint-icon-wifi-off"></i>
            <p><?php esc_html_e('Could not connect to the marketplace. Please check your connection and try again.', 'latepoint-plus'); ?></p>
            <button type="button" class="latepoint-btn latepoint-btn-sm latepoint-btn-primary" id="lp-marketplace-retry">
                <?php esc_html_e('Retry', 'latepoint-plus'); ?>
            </button>
        </div>

        <!-- Empty state -->
        <div id="lp-marketplace-empty" class="lp-marketplace-empty" style="display:none;">
            <i class="latepoint-icon latepoint-icon-package"></i>
            <p><?php esc_html_e('No 3rd party add-ons found yet. Check back soon!', 'latepoint-plus'); ?></p>
        </div>

        <!-- Grid: injected by JS -->
        <div id="lp-marketplace-grid" class="lp-modules-grid" style="display:none;"></div>

    </div><!-- /lp-tab-third-party -->

</div><!-- /lp-addons-wrap -->


<!-- ============================================================
     STYLES
============================================================ -->
<style>
    /* ---- Wrapper ---- */
    .lp-addons-wrap { max-width: 100%; }

    /* ---- Tab Nav ---- */
    .lp-tab-nav {
        display: flex;
        align-items: center;
        gap: 4px;
        margin-bottom: 24px;
        border-bottom: 2px solid #e8ecf0;
        padding-bottom: 0;
    }
    .lp-tab-btn {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 10px 18px;
        background: none;
        border: none;
        border-bottom: 2px solid transparent;
        margin-bottom: -2px;
        font-size: 13px;
        font-weight: 600;
        color: #6c788c;
        cursor: pointer;
        transition: color 0.15s, border-color 0.15s;
        line-height: 1;
    }
    .lp-tab-btn:hover  { color: var(--latepoint-color-primary, #635dff); }
    .lp-tab-btn.is-active {
        color: var(--latepoint-color-primary, #635dff);
        border-bottom-color: var(--latepoint-color-primary, #635dff);
    }
    .lp-tab-btn .latepoint-icon { font-size: 14px; }
    .lp-tab-badge {
        font-size: 9px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background: linear-gradient(135deg, #635dff 0%, #a78bfa 100%);
        color: #fff;
        padding: 2px 6px;
        border-radius: 20px;
    }

    /* ---- Tab Panels ---- */
    .lp-tab-panel { display: none; }
    .lp-tab-panel.is-active { display: block; }

    /* ---- Section ---- */
    .lp-section { margin-bottom: 32px; }
    .lp-section-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #e8ecf0;
    }
    .lp-section-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #515e75;
        margin: 0;
    }
    .lp-section-title .latepoint-icon { font-size: 14px; color: #22c55e; }
    .lp-section-title-beta .latepoint-icon { color: #f59e0b; }
    .lp-section-title-soon .latepoint-icon { color: #8b5cf6; }
    .lp-section-action .os-form-toggler { margin-bottom: 0; }

    /* ---- Grid ---- */
    .lp-modules-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
    }
    @media (max-width: 1400px) { .lp-modules-grid { grid-template-columns: repeat(3, 1fr); } }
    @media (max-width: 1100px) { .lp-modules-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width:  640px) { .lp-modules-grid { grid-template-columns: 1fr; } }

    /* ---- Card ---- */
    .lp-module-card {
        background: #fff;
        border: 1px solid #e2e7ee;
        border-radius: 8px;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        transition: box-shadow 0.15s, transform 0.15s, border-color 0.15s;
    }
    .lp-module-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.07); transform: translateY(-2px); }
    .lp-module-card.is-active  { border-color: var(--latepoint-color-primary, #635dff); }
    .lp-module-card.is-disabled { opacity: 0.65; }
    .lp-module-card.is-disabled .lp-module-card-header { filter: grayscale(0.6); }

    /* Card header */
    .lp-module-card-header {
        height: 130px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: #f5f6f8;
    }
    .lp-module-card-header.has-image { background: transparent; }
    .lp-module-header-label {
        font-size: 17px;
        font-weight: 700;
        color: #2c3e50;
        text-align: center;
    }

    /* Card body */
    .lp-module-card-body {
        padding: 14px 16px;
        flex-grow: 1;
        border-top: 1px solid #f0f2f5;
    }
    .lp-module-title-row { display: flex; align-items: center; gap: 7px; margin-bottom: 5px; }
    .lp-module-icon { color: #8f9ba9; font-size: 13px; flex-shrink: 0; }
    .lp-module-name { font-size: 13px; font-weight: 600; color: #1f2735; }
    .lp-module-desc { font-size: 12px; color: #6c788c; line-height: 1.5; margin: 0; }

    /* Card footer */
    .lp-module-card-footer {
        padding: 10px 14px;
        background: #f9fafb;
        border-top: 1px solid #e8ecf0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-height: 46px;
    }
    .lp-module-badges { display: flex; flex-wrap: wrap; gap: 4px; }
    .lp-module-toggle .os-form-toggler { margin-bottom: 0; }

    /* ---- Badges ---- */
    .lp-badge {
        display: inline-block;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        padding: 2px 6px;
        border-radius: 4px;
        border: 1px solid transparent;
    }
    .lp-badge-grey   { background: #f0f2f5; color: #515e75; border-color: #d9dee6; }
    .lp-badge-red    { background: #ffebee; color: #c62828; border-color: #ffcdd2; }
    .lp-badge-orange { background: #fff3e0; color: #ef6c00; border-color: #ffe0b2; }
    .lp-badge-teal   { background: #e0f2f1; color: #00796b; border-color: #b2dfdb; }
    .lp-badge-purple { background: #f3e5f5; color: #7b1fa2; border-color: #e1bee7; }
    .lp-badge-green  { background: #e8f5e9; color: #2e7d32; border-color: #c8e6c9; }

    /* ---- 3rd Party Buy Button ---- */
    .lp-buy-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        background: var(--latepoint-color-primary, #635dff);
        color: #fff !important;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        transition: opacity 0.15s, transform 0.1s;
        white-space: nowrap;
    }
    .lp-buy-btn:hover { opacity: 0.88; transform: translateY(-1px); }
    .lp-buy-btn .lp-buy-price {
        background: rgba(255,255,255,0.22);
        border-radius: 4px;
        padding: 1px 5px;
        font-size: 11px;
    }

    /* ---- Marketplace States ---- */
    .lp-marketplace-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 24px;
        padding: 20px 24px;
        background: linear-gradient(135deg, #f0efff 0%, #f5f3ff 100%);
        border: 1px solid #ddd9ff;
        border-radius: 10px;
    }
    .lp-marketplace-header h3 {
        margin: 0 0 4px;
        font-size: 15px;
        font-weight: 700;
        color: #1f2735;
    }
    .lp-marketplace-header p {
        margin: 0;
        font-size: 12px;
        color: #6c788c;
        line-height: 1.5;
    }
    .lp-marketplace-header-actions { flex-shrink: 0; }

    .lp-marketplace-loading,
    .lp-marketplace-error,
    .lp-marketplace-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 12px;
        padding: 60px 20px;
        text-align: center;
        color: #6c788c;
        font-size: 13px;
    }
    .lp-marketplace-error .latepoint-icon,
    .lp-marketplace-empty .latepoint-icon {
        font-size: 36px;
        opacity: 0.4;
    }

    /* Spinner */
    .lp-marketplace-spinner {
        width: 36px;
        height: 36px;
        border: 3px solid #e2e7ee;
        border-top-color: var(--latepoint-color-primary, #635dff);
        border-radius: 50%;
        animation: lp-spin 0.7s linear infinite;
    }
    @keyframes lp-spin { to { transform: rotate(360deg); } }

    /* Developer chip on marketplace cards */
    .lp-card-developer {
        font-size: 11px;
        color: #9aa3b0;
        margin: 2px 0 0;
    }
</style>


<!-- ============================================================
     SCRIPT
============================================================ -->
<script>
(function ($) {
    'use strict';

    // --- Tab switching ---
    $('.lp-tab-btn').on('click', function () {
        var target = $(this).data('tab');
        $('.lp-tab-btn').removeClass('is-active');
        $(this).addClass('is-active');
        $('.lp-tab-panel').removeClass('is-active');
        $('#lp-tab-' + target).addClass('is-active');

        if (target === 'third-party' && !$('#lp-marketplace-grid').data('loaded')) {
            loadMarketplace();
        }
    });

    // --- Refresh / retry ---
    $('#lp-marketplace-refresh, #lp-marketplace-retry').on('click', function () {
        $('#lp-marketplace-grid').data('loaded', false);
        loadMarketplace();
    });

    // --- Our-addons form saved ---
    window.latepoint_plus_addons_saved = function () {
        setTimeout(function () { location.reload(); }, 1200);
    };

    // --- Fetch marketplace ---
    function loadMarketplace() {
        $('#lp-marketplace-loading').show();
        $('#lp-marketplace-error').hide();
        $('#lp-marketplace-empty').hide();
        $('#lp-marketplace-grid').hide().empty();

        var feedUrls = <?php echo wp_json_encode($third_party_feed_urls); ?>;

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
        var $grid = $('#lp-marketplace-grid');
        $grid.empty();

        $.each(addons, function (i, addon) {
            var isActive    = addon.is_active || false;
            var imageHtml   = addon.image_url
                ? '<div class="lp-module-card-header has-image" style="background-image:url(' + escAttr(addon.image_url) + ');background-size:cover;background-position:center;"></div>'
                : '<div class="lp-module-card-header"><span class="lp-module-header-label">' + esc(addon.title) + '</span></div>';

            var devHtml = addon.developer_name
                ? '<p class="lp-card-developer">' + esc(addon.developer_name) + '</p>'
                : '';

            var footerRight;
            if (isActive) {
                footerRight = '<span class="lp-badge lp-badge-green">✓ Activated</span>';
            } else {
                var priceLabel = addon.price ? '<span class="lp-buy-price">' + esc(addon.price) + '</span>' : '';
                footerRight = '<a href="' + escAttr(addon.buy_url || '#') + '" target="_blank" rel="noopener noreferrer" class="lp-buy-btn">' +
                              'Buy Now ' + priceLabel + '</a>';
            }

            var badgeHtml = '';
            if (isActive) {
                // no extra badge needed — shown in footer
            } else if (addon.badge) {
                badgeHtml = '<span class="lp-badge lp-badge-orange">' + esc(addon.badge) + '</span>';
            }

            var $card = $([
                '<div class="lp-module-card' + (isActive ? ' is-active' : '') + '">',
                    imageHtml,
                    '<div class="lp-module-card-body">',
                        '<div class="lp-module-title-row">',
                            '<span class="lp-module-name">' + esc(addon.title) + '</span>',
                        '</div>',
                        devHtml,
                        '<p class="lp-module-desc">' + esc(addon.description || '') + '</p>',
                    '</div>',
                    '<div class="lp-module-card-footer">',
                        '<div class="lp-module-badges">' + badgeHtml + '</div>',
                        footerRight,
                    '</div>',
                '</div>'
            ].join(''));

            $grid.append($card);
        });

        $grid.show();
        $('#lp-marketplace-grid').data('loaded', true);
    }

    function esc(str) {
        return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function escAttr(str) {
        return esc(str).replace(/'/g, '&#39;');
    }

}(jQuery));
</script>