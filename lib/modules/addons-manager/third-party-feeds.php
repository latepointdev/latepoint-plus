<?php
/**
 * Third-Party Marketplace Feeds
 * ----------------------------------------------------------------
 * Add developer feed URLs here. Each entry must have:
 *   - 'name'  (string) Developer / provider name – for reference only.
 *   - 'url'   (string) URL to a JSON endpoint that returns addon data.
 *
 * The JSON endpoint should return:
 * {
 *   "addons": [
 *     {
 *       "title":          "Addon Name",          // required
 *       "description":    "Short description",   // recommended
 *       "image_url":      "https://...",          // optional  – card banner image
 *       "developer_name": "Acme Dev",             // optional  – shown under title
 *       "price":          "$49",                  // optional  – shown on Buy button
 *       "buy_url":        "https://...",          // required  – where Buy button points
 *       "plugin_slug":    "my-addon/my-addon.php",// optional  – marks as Activated if installed
 *       "badge":          "NEW"                   // optional  – small label on card
 *     }
 *   ]
 * }
 *
 * To add a feed, duplicate one of the array entries below and fill in the details.
 * ----------------------------------------------------------------
 */

if (!defined('ABSPATH')) exit;

return [

    // ── Your own official feed (always included) ──────────────────
    [
        'name' => 'LatePoint Official',
        'url'  => 'https://latepoint.com/wp-json/lp-marketplace/v1/addons',
    ],

    // ── 3rd Party Developer Feeds ─────────────────────────────────
    // Add entries below. Example:
    //
    // [
    //     'name' => 'Acme Dev',
    //     'url'  => 'https://acmedev.com/wp-json/lp-addons/v1/list',
    // ],

];
