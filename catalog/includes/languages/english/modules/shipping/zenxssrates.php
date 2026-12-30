<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * Legacy language file for Zen Cart versions that load module
 * language files by define() instead of the lang.*.php array form.
 * @license GNU General Public License v2.0
 */
if (!defined('MODULE_SHIPPING_ZENXSSRATES_TEXT_TITLE')) {
    define('MODULE_SHIPPING_ZENXSSRATES_TEXT_TITLE', 'zenX ShipStation Rates');
    define('MODULE_SHIPPING_ZENXSSRATES_TEXT_DESCRIPTION', 'Live parcel rates and LTL freight quotes from your own ShipStation account. A ShipStation account is required for live rates; freight also needs a freight provider connected in ShipStation. API v2 mode quotes parcel + freight; classic key + secret mode quotes parcel only. Demo mode shows sample rates and does not need an account. Quote only — labels and freight are booked in ShipStation.');
    define('MODULE_SHIPPING_ZENXSSRATES_TEXT_WAY', 'Parcel');
    define('MODULE_SHIPPING_ZENXSSRATES_TEXT_FREE', 'Free Shipping');
    define('MODULE_SHIPPING_ZENXSSRATES_TEXT_ERROR', 'Shipping rates are unavailable for this order right now. Please contact us for a shipping quote.');
}
