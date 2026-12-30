<?php
/**
 * @license GNU General Public License v2.0
 */
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX ShipStation Rates',
    'pluginDescription' => 'Standalone ShipStation quoting for Zen Cart: live parcel rates (UPS, FedEx, USPS and any carrier connected in ShipStation) plus LTL freight quotes through a freight provider connected in ShipStation (for example Worldwide Express), at checkout. A ShipStation account owned by the store is required for live rates; freight also needs a connected freight provider in ShipStation. API v2 mode quotes parcel + freight; classic key + secret mode quotes parcel only. Demo mode shows labelled sample rates with no account so checkout can be tested first. Quote only: this plugin does not purchase labels, book freight, or provide tracking - labels and freight are booked in ShipStation. Encapsulated plugin, no core file changes, no tables of its own. ShipStation is a trademark of its owner; not affiliated with or endorsed by ShipStation.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.2 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.1 2026-12-23: Freight Rate Type setting (commercial/retail, freight only; parcel carriers keep their existing account/list setting) with Commercial and Retail Freight Provider Account ID fields - the setting chooses which freight provider account connected in ShipStation quotes LTL freight, falling back to the existing Freight Provider Account ID then auto-discovery; connection check now shows freight provider account IDs so they can be pasted into those fields; v1.0.0 2026-12-23: initial release. Standalone ShipStation parcel + LTL freight quoting (API v2, classic parcel fallback, demo mode), ship-from address or ShipStation warehouse, carrier/service allowlists, freight minimum weight and delivery-location accessorials, markup/handling, free parcel shipping threshold, Tools connection check + test quote. Zen Cart 2.0.0-2.2.3 (installer copies the shipping module into the webroot on 2.0.0/2.0.1, which have no encapsulated module discovery).',
    'pluginGroups' => [],
];
