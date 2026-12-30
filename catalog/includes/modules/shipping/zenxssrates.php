<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX ShipStation Rates — standalone ShipStation quoting for Zen Cart.
 *
 * Parcel rates (UPS / FedEx / USPS and any other carrier connected in
 * ShipStation) plus LTL freight quotes through a freight provider
 * connected in ShipStation (for example Worldwide Express). That is
 * all this module does: it quotes. It never buys labels, books
 * freight, or tracks shipments — that happens in ShipStation.
 *
 * API modes:
 *  - v2 (recommended): ShipStation API v2 key. Parcel via
 *    POST https://api.shipstation.com/v2/rates (carriers discovered
 *    from GET /v2/carriers unless pinned), freight via
 *    POST /v2/freight/quotes (provider discovered from
 *    GET /v2/freight/provider_accounts unless pinned).
 *  - classic: legacy ShipStation API key + secret, parcel only,
 *    store origin only (ssapi.shipstation.com/shipments/getrates).
 *
 * A ShipStation account owned by the store is required for live
 * rates. Demo mode returns clearly labelled sample rates with no
 * account and no API call, so the checkout flow can be tested first.
 *
 * Settings live in Modules > Shipping > zenX ShipStation Rates.
 * Tools > zenX ShipStation Rates has a connection check and a test
 * quote form. No tables of its own, no product columns, no core edits.
 *
 * @license GNU General Public License v2.0
 * ShipStation is a trademark of its owner; this plugin is not
 * affiliated with or endorsed by ShipStation.
 */
class zenxssrates
{
    public $code = 'zenxssrates';
    public $title;
    public $description;
    public $icon = '';
    public $enabled = false;
    public $sort_order = 0;
    public $tax_class = 0;
    public $tax_basis = 'Store';
    public $quotes = [];

    private $carrierIds = null;
    private $carrierCodes = [];
    private $freightProviderId = null;
    private $lastError = '';

    public function __construct()
    {
        $this->title = defined('MODULE_SHIPPING_ZENXSSRATES_TEXT_TITLE')
            ? MODULE_SHIPPING_ZENXSSRATES_TEXT_TITLE : 'zenX ShipStation Rates';
        $this->description = defined('MODULE_SHIPPING_ZENXSSRATES_TEXT_DESCRIPTION')
            ? MODULE_SHIPPING_ZENXSSRATES_TEXT_DESCRIPTION : '';
        $this->sort_order = (int)$this->cfg('SORT_ORDER', '0');
        $this->tax_class = (int)$this->cfg('TAX_CLASS', '0');
        $this->tax_basis = $this->cfg('TAX_BASIS', 'Store');
        $this->enabled = $this->cfgBool('STATUS');
    }

    /* ---------------- configuration helpers ---------------- */

    public function cfg(string $suffix, string $default = ''): string
    {
        $key = 'MODULE_SHIPPING_ZENXSSRATES_' . $suffix;
        if (defined($key)) {
            $value = trim((string)constant($key));
            return $value !== '' ? $value : $default;
        }
        return $default;
    }

    public function cfgBool(string $suffix, bool $default = false): bool
    {
        $key = 'MODULE_SHIPPING_ZENXSSRATES_' . $suffix;
        if (!defined($key)) {
            return $default;
        }
        return in_array(strtolower(trim((string)constant($key))),
            ['true', '1', 'yes', 'on'], true);
    }

    private function cfgList(string $suffix, string $default = ''): array
    {
        $raw = $this->cfg($suffix, $default);
        if ($raw === '') {
            return [];
        }
        return array_values(array_filter(array_map(
            static fn($v) => strtolower(trim($v)), explode(',', $raw))));
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    /* ---------------- Zen Cart module plumbing ---------------- */

    public function check(): bool
    {
        global $db;
        $row = $db->Execute(
            "SELECT configuration_value FROM " . TABLE_CONFIGURATION .
            " WHERE configuration_key = 'MODULE_SHIPPING_ZENXSSRATES_STATUS' LIMIT 1");
        return !$row->EOF;
    }

    public function keys(): array
    {
        return array_keys(self::settingDefs());
    }

    public function install(): void
    {
        global $db;
        $sort = 0;
        foreach (self::settingDefs() as $key => $def) {
            $sort++;
            $exists = $db->Execute(
                "SELECT configuration_id FROM " . TABLE_CONFIGURATION .
                " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
            if (!$exists->EOF) {
                continue;
            }
            $db->Execute(
                "INSERT INTO " . TABLE_CONFIGURATION .
                " (configuration_title, configuration_key, configuration_value," .
                " configuration_description, configuration_group_id, sort_order," .
                " set_function, use_function, date_added) VALUES ('" .
                $db->prepare_input($def[0]) . "', '" . $db->prepare_input($key) .
                "', '" . $db->prepare_input($def[1]) . "', '" .
                $db->prepare_input($def[2]) . "', '6', " . $sort . ", " .
                (isset($def[3]) && $def[3] !== null
                    ? "'" . $db->prepare_input($def[3]) . "'" : 'NULL') . ", " .
                (isset($def[4]) && $def[4] !== null
                    ? "'" . $db->prepare_input($def[4]) . "'" : 'NULL') .
                ", NOW())");
        }
    }

    public function remove(): void
    {
        global $db;
        $db->Execute(
            "DELETE FROM " . TABLE_CONFIGURATION .
            " WHERE configuration_key IN ('" .
            implode("', '", array_map(
                static fn($k) => str_replace("'", "''", $k),
                array_keys(self::settingDefs()))) . "')");
    }

    /** key => [title, default, description, set_function, use_function] */
    public static function settingDefs(): array
    {
        $bool = "zen_cfg_select_option(array('True', 'False'), ";
        return [
            'MODULE_SHIPPING_ZENXSSRATES_STATUS' => [
                'Enable zenX ShipStation Rates', 'False',
                'Quote parcel and freight rates from your ShipStation account at checkout. Leave off until your API key is entered and a test quote looks right (Tools > zenX ShipStation Rates), or turn on Demo Mode to test without an account.',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_DEMO_MODE' => [
                'Demo Mode (sample rates, no account)', 'False',
                'Show clearly labelled sample parcel and freight rates with no ShipStation account and no API call. For testing the checkout flow only — never leave demo mode on in a live store.',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_API_MODE' => [
                'ShipStation API Mode', 'v2',
                'v2 uses a ShipStation API v2 key and quotes parcel + freight. classic uses a legacy API key + secret and quotes parcel only from the store origin.',
                "zen_cfg_select_option(array('v2', 'classic'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_V2_API_KEY' => [
                'ShipStation v2 API Key', '',
                'ShipStation > Settings > Account > API Settings > API Version V2 > Generate API Key. Required for v2 mode (parcel + freight).',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_CLASSIC_API_KEY' => [
                'ShipStation Classic API Key', '',
                'Classic mode only: legacy ShipStation API key (parcel only).',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_CLASSIC_API_SECRET' => [
                'ShipStation Classic API Secret', '',
                'Classic mode only: legacy ShipStation API secret.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_NAME' => [
                'Ship-From Name', '',
                'Name/company parcels and freight ship from. Blank uses the store name.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_ADDRESS' => [
                'Ship-From Street Address', '',
                'Street address parcels and freight ship from.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_CITY' => [
                'Ship-From City', '', 'City parcels and freight ship from.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_STATE' => [
                'Ship-From State', '', 'Two-letter state, e.g. FL.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_POSTCODE' => [
                'Ship-From Postcode', '', 'ZIP/postcode parcels and freight ship from.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_COUNTRY' => [
                'Ship-From Country', 'US', 'Two-letter country code.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_ORIGIN_PHONE' => [
                'Ship-From Phone', '',
                'Phone sent with the ship-from address. Blank uses the store customer-service phone.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_WAREHOUSE_ID' => [
                'ShipStation Warehouse ID (optional)', '',
                'v2 parcel only: rate from this ShipStation warehouse instead of the ship-from address above. Blank = use the address.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_CARRIERS' => [
                'Parcel Carriers to Quote', 'ups, fedex, usps',
                'Comma list of carrier codes to quote (ups, fedex, usps). Blank = every carrier connected in ShipStation. Carriers must be connected in ShipStation first.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_CARRIER_IDS' => [
                'Pinned Carrier IDs (optional)', '',
                'Comma list of ShipStation carrier IDs to rate with, instead of auto-discovering connected carriers. Blank = auto-discover (recommended).',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_SERVICES' => [
                'Service Codes to Offer (optional)', '',
                'Comma list of ShipStation service codes to offer, e.g. ups_ground, fedex_home_delivery, usps_ground_advantage. Blank = every service the carriers return.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_CONFIRMATION' => [
                'Delivery Confirmation', 'none',
                'Confirmation option sent with parcel rate requests.',
                "zen_cfg_select_option(array('none', 'delivery', 'signature', 'adult_signature'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_RESIDENTIAL' => [
                'Destination Is Residential', 'True',
                'Rate parcel and freight as residential delivery (adds residential/liftgate accessorials where the carrier charges them). Turn off if you mostly ship to businesses with docks.',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_ENABLED' => [
                'Enable Freight (LTL) Quoting', 'True',
                'Quote LTL freight through a freight provider connected in ShipStation (Settings > Shipping > Carriers > Your Freight Providers). v2 mode only.',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_MODE' => [
                'When to Quote Freight', 'auto',
                'auto = parcel under the freight minimum weight, freight at/over it. parcel = never freight. freight = always freight. both = offer parcel and freight side by side.',
                "zen_cfg_select_option(array('auto', 'parcel', 'freight', 'both'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_MIN_WEIGHT' => [
                'Freight Minimum Weight (lb)', '150',
                'In auto mode, shipments at or over this weight quote freight instead of parcel.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_PROVIDER_ID' => [
                'Freight Provider Account ID (optional)', '',
                'Pin a specific ShipStation freight provider account. Blank = first connected provider (recommended when you have one). Used as the fallback when the Commercial/Retail provider ID below is blank.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_RATE_TIER' => [
                'Freight Rate Type (Retail / Commercial)', 'commercial',
                'Freight (LTL) only - parcel carriers keep their existing account/list rate setting. commercial = negotiated/aggressive freight pricing (for example a Worldwide Express commercial account); retail = standard freight pricing. The price itself comes from the freight provider account connected in ShipStation, so this setting chooses which connected account quotes: enter that account ID in the matching Commercial or Retail Freight Provider Account ID field below. A blank ID falls back to the Freight Provider Account ID field, then to the first connected provider. With only one freight provider connected in ShipStation, changing this setting alone does not change the price - connect both the retail and commercial accounts in ShipStation first. This is not the delivery location: residential vs commercial address is set separately.',
                "zen_cfg_select_option(array('commercial', 'retail'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_COMMERCIAL_PROVIDER_ID' => [
                'Commercial Freight Provider Account ID (optional)', '',
                'ShipStation freight provider account ID for the commercial (negotiated/aggressive) freight account, used when Freight Rate Type is commercial. Blank = fall back to the Freight Provider Account ID field, then the first connected provider.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_RETAIL_PROVIDER_ID' => [
                'Retail Freight Provider Account ID (optional)', '',
                'ShipStation freight provider account ID for the retail (standard pricing) freight account, used when Freight Rate Type is retail. Blank = fall back to the Freight Provider Account ID field, then the first connected provider.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_CLASS' => [
                'Default Freight Class', '50',
                'NMFC freight class sent with freight quotes (50, 55, 60, 65, 70, 77.5, 85, 92.5, 100, 110, 125, 150, 175, 200, 250, 300, 400, 500).',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_LIFTGATE' => [
                'Freight Liftgate Delivery', 'True',
                'Ask for liftgate delivery on freight quotes (not applied to dock or terminal-pickup locations).',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_NOTIFY' => [
                'Freight Notify Before Delivery', 'True',
                'Ask the freight carrier to notify the customer before delivery.',
                $bool, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREIGHT_LOCATION' => [
                'Freight Delivery Location', 'residential',
                'Location type sent with freight quotes. residential adds residential + liftgate accessorials; commercial_dock drops liftgate; terminal holds at the carrier terminal for pickup.',
                "zen_cfg_select_option(array('residential', 'commercial', 'commercial_dock', 'construction', 'terminal'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_PALLET_LENGTH' => [
                'Pallet Length (in)', '48', 'Freight handling-unit length.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_PALLET_WIDTH' => [
                'Pallet Width (in)', '40', 'Freight handling-unit width.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_PALLET_HEIGHT' => [
                'Pallet Height (in)', '48', 'Freight handling-unit height (loaded).', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_DEFAULT_LENGTH' => [
                'Default Package Length (in)', '12',
                'Parcel package length used when a product has no dimensions.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_DEFAULT_WIDTH' => [
                'Default Package Width (in)', '12',
                'Parcel package width used when a product has no dimensions.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_DEFAULT_HEIGHT' => [
                'Default Package Height (in)', '12',
                'Parcel package height used when a product has no dimensions.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_MAX_PACKAGE_WEIGHT' => [
                'Max Package Weight (lb)', '70',
                'Heavier carts split into packages of at most this weight for parcel rating.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_MARKUP_PERCENT' => [
                'Markup Percent', '0',
                'Percent added to every quoted rate (0 = pass the ShipStation rate through unchanged).',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_HANDLING_FEE' => [
                'Handling Fee', '0',
                'Flat amount added to every quoted rate.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_FREE_OVER' => [
                'Free Parcel Shipping Over (subtotal)', '0',
                'Cart subtotal at/over which parcel shipping is free (0 = off). Freight is never free through this setting.',
                null, null],
            'MODULE_SHIPPING_ZENXSSRATES_SORT_ORDER' => [
                'Sort Order', '0', 'Display order among shipping modules.', null, null],
            'MODULE_SHIPPING_ZENXSSRATES_TAX_CLASS' => [
                'Tax Class', '0', 'Tax class applied to shipping charges.',
                'zen_cfg_pull_down_tax_classes(', 'zen_get_tax_class_title'],
            'MODULE_SHIPPING_ZENXSSRATES_TAX_BASIS' => [
                'Tax Basis', 'Store', 'Basis on which shipping tax is calculated.',
                "zen_cfg_select_option(array('Store', 'Shipping', 'Billing'), ", null],
            'MODULE_SHIPPING_ZENXSSRATES_ZONE' => [
                'Shipping Zone', '0',
                'Only quote for this zone (0 = all zones).',
                'zen_cfg_pull_down_zone_classes(', 'zen_get_zone_class_title'],
            'MODULE_SHIPPING_ZENXSSRATES_DEBUG' => [
                'Debug Logging', 'False',
                'Log ShipStation requests/responses (API key never logged) to the Zen Cart logs directory. Turn off when done troubleshooting.',
                $bool, null],
        ];
    }

    /* ---------------- destination / packages ---------------- */

    private function destination(): array
    {
        global $order;
        $d = $order->delivery ?? [];
        return [
            'name' => trim(($d['firstname'] ?? '') . ' ' . ($d['lastname'] ?? '')),
            'company' => (string)($d['company'] ?? ''),
            'address' => (string)($d['street_address'] ?? ''),
            'city' => (string)($d['city'] ?? ''),
            'state' => (string)($d['state'] ?? ''),
            'postcode' => (string)($d['postcode'] ?? ''),
            'country' => (string)($d['country']['iso_code_2'] ?? 'US'),
            'residential' => $this->cfgBool('RESIDENTIAL', true)
                && trim((string)($d['company'] ?? '')) === '',
        ];
    }

    private function origin(): array
    {
        $name = $this->cfg('ORIGIN_NAME');
        if ($name === '' && defined('STORE_NAME')) {
            $name = trim((string)STORE_NAME);
        }
        return [
            'name' => $name,
            'address' => $this->cfg('ORIGIN_ADDRESS'),
            'city' => $this->cfg('ORIGIN_CITY'),
            'state' => $this->cfg('ORIGIN_STATE'),
            'postcode' => $this->cfg('ORIGIN_POSTCODE'),
            'country' => $this->cfg('ORIGIN_COUNTRY', 'US'),
        ];
    }

    private function originPhone(): string
    {
        $phone = $this->cfg('ORIGIN_PHONE');
        if ($phone === '' && defined('STORE_TELEPHONE_CUST_SERVICE')) {
            $phone = trim((string)STORE_TELEPHONE_CUST_SERVICE);
        }
        return $phone;
    }

    /** Largest product dimensions in the cart, when the columns exist. */
    private function cartDimensions(): array
    {
        $dims = [
            max(1.0, (float)$this->cfg('DEFAULT_LENGTH', '12')),
            max(1.0, (float)$this->cfg('DEFAULT_WIDTH', '12')),
            max(1.0, (float)$this->cfg('DEFAULT_HEIGHT', '12')),
        ];
        try {
            global $db;
            if (!isset($_SESSION['cart']) || !is_object($_SESSION['cart'])
                || !method_exists($_SESSION['cart'], 'get_products')) {
                return $dims;
            }
            $ids = [];
            foreach ($_SESSION['cart']->get_products() as $item) {
                $id = (int)($item['id'] ?? 0);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
            if ($ids === []) {
                return $dims;
            }
            $rows = $db->Execute(
                "SELECT MAX(products_length) AS l, MAX(products_width) AS w," .
                " MAX(products_height) AS h FROM " . TABLE_PRODUCTS .
                " WHERE products_id IN (" . implode(',', array_keys($ids)) . ")");
            if (!$rows->EOF) {
                foreach ([0 => 'l', 1 => 'w', 2 => 'h'] as $i => $k) {
                    $v = (float)($rows->fields[$k] ?? 0);
                    if ($v > 0) {
                        $dims[$i] = max($dims[$i], $v);
                    }
                }
            }
        } catch (Throwable $e) {
            // Dimension columns are optional; defaults apply.
        }
        return $dims;
    }

    public function buildPackages(float $totalWeight): array
    {
        $totalWeight = max(0.1, $totalWeight);
        $max = max(1.0, (float)$this->cfg('MAX_PACKAGE_WEIGHT', '70'));
        $boxes = max(1, (int)ceil($totalWeight / $max));
        global $shipping_num_boxes;
        if (!empty($shipping_num_boxes) && (int)$shipping_num_boxes > $boxes) {
            $boxes = (int)$shipping_num_boxes;
        }
        [$l, $w, $h] = $this->cartDimensions();
        $packages = [];
        $remaining = $totalWeight;
        for ($i = 0; $i < $boxes; $i++) {
            $weight = $i === $boxes - 1
                ? $remaining
                : round($totalWeight / $boxes, 2);
            $remaining -= $weight;
            $packages[] = [
                'weight' => max(0.1, round($weight, 2)),
                'length' => $l, 'width' => $w, 'height' => $h,
            ];
        }
        return $packages;
    }

    /* ---------------- ShipStation API ---------------- */

    private function debugLog(string $label, string $body): void
    {
        if (!$this->cfgBool('DEBUG') || !defined('DIR_FS_LOGS')) {
            return;
        }
        $line = date('Y-m-d H:i:s') . ' ' . $label . ' ' .
            substr(preg_replace('/\s+/', ' ', $body), 0, 2000) . "\n";
        @file_put_contents(DIR_FS_LOGS . '/zenxssrates.log', $line, FILE_APPEND);
    }

    public function v2Request(string $method, string $path, ?array $payload = null)
    {
        if (!in_array(strtoupper($method), ['GET', 'POST'], true)
            || !preg_match('#^/v2/[A-Za-z0-9/_-]+$#', $path)) {
            return null;
        }
        $key = $this->cfg('V2_API_KEY');
        if ($key === '') {
            $this->lastError = 'No ShipStation v2 API key entered.';
            return null;
        }
        $ch = curl_init('https://api.shipstation.com' . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json', 'api-key: ' . $key],
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $this->debugLog("v2 $method $path HTTP $status",
            $body === false ? $error : (string)$body);
        if ($body === false || $status < 200 || $status >= 300) {
            $this->lastError = "ShipStation v2 $method $path returned HTTP $status.";
            return null;
        }
        $decoded = json_decode((string)$body, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** Connected parcel carrier IDs, limited to the ticked carriers. */
    public function discoverCarrierIds(): array
    {
        if ($this->carrierIds === null) {
            $pinned = array_values(array_filter(array_map(
                'trim', explode(',', $this->cfg('CARRIER_IDS')))));
            if ($pinned !== []) {
                $this->carrierIds = $pinned;
            } else {
                $ids = [];
                $resp = $this->v2Request('GET', '/v2/carriers');
                foreach (($resp['carriers'] ?? []) as $carrier) {
                    if (!empty($carrier['disabled_by_billing_plan'])
                        || (isset($carrier['send_rates'])
                            && $carrier['send_rates'] === false)
                        || empty($carrier['carrier_id'])) {
                        continue;
                    }
                    $id = (string)$carrier['carrier_id'];
                    $ids[] = $id;
                    $code = strtolower((string)(
                        $carrier['carrier_code'] ?? $carrier['code'] ?? ''));
                    if ($code === '' && !empty($carrier['friendly_name'])) {
                        $name = strtolower((string)$carrier['friendly_name']);
                        $code = strpos($name, 'ups') !== false ? 'ups'
                            : (strpos($name, 'fedex') !== false ? 'fedex'
                            : ((strpos($name, 'usps') !== false
                                || strpos($name, 'stamps') !== false)
                                ? 'usps' : ''));
                    }
                    if ($code === 'stamps_com') {
                        $code = 'usps';
                    }
                    $code = (string)preg_replace('/_walleted$/', '', $code);
                    if ($code !== '') {
                        $this->carrierCodes[$id] = $code;
                    }
                }
                $this->carrierIds = $ids;
            }
        }
        $wanted = $this->cfgList('CARRIERS');
        if ($wanted === [] || $this->carrierCodes === []) {
            return $this->carrierIds;
        }
        $filtered = [];
        foreach ($this->carrierIds as $id) {
            $code = $this->carrierCodes[$id] ?? '';
            if ($code === '' || in_array($code, $wanted, true)) {
                $filtered[] = $id;
            }
        }
        return $filtered;
    }

    public function discoverFreightProviderId(): string
    {
        if ($this->freightProviderId !== null) {
            return $this->freightProviderId;
        }
        $tier = strtolower(trim($this->cfg(
            'FREIGHT_RATE_TIER', 'commercial')));
        if ($tier !== 'retail') {
            $tier = 'commercial';
        }
        $pinned = $this->cfg('FREIGHT_' . strtoupper($tier)
            . '_PROVIDER_ID');
        if ($pinned === '') {
            $pinned = $this->cfg('FREIGHT_PROVIDER_ID');
        }
        if ($pinned !== '') {
            return $this->freightProviderId = $pinned;
        }
        $resp = $this->v2Request('GET', '/v2/freight/provider_accounts');
        $accounts = $resp['freight_provider_accounts'] ?? [];
        return $this->freightProviderId =
            (string)($accounts[0]['freight_provider_account_id'] ?? '');
    }

    /** Names only — for the admin connection check. Never keys. */
    public function connectionInfo(): array
    {
        $info = ['carriers' => [], 'freight_providers' => [], 'error' => ''];
        if ($this->cfgBool('DEMO_MODE')) {
            $info['error'] = 'Demo mode is on; no API call made.';
            return $info;
        }
        if ($this->cfg('API_MODE', 'v2') !== 'v2') {
            $info['error'] = 'Classic mode: parcel only, no carrier discovery.';
            return $info;
        }
        $resp = $this->v2Request('GET', '/v2/carriers');
        foreach (($resp['carriers'] ?? []) as $carrier) {
            $info['carriers'][] = (string)(
                $carrier['friendly_name'] ?? $carrier['carrier_code'] ?? 'Carrier');
        }
        $resp = $this->v2Request('GET', '/v2/freight/provider_accounts');
        foreach (($resp['freight_provider_accounts'] ?? []) as $account) {
            $info['freight_providers'][] = (string)(
                $account['provider_name'] ?? $account['name']
                ?? 'Freight provider')
                . ' (account ID: '
                . (string)($account['freight_provider_account_id'] ?? '')
                . ')';
        }
        $info['error'] = $this->lastError;
        return $info;
    }

    private function addressPayload(array $addr, bool $residential, string $fallbackName): array
    {
        return [
            'name' => ($addr['name'] ?? '') !== '' ? $addr['name'] : $fallbackName,
            'company_name' => ($addr['company'] ?? '') !== ''
                ? $addr['company']
                : (($addr['name'] ?? '') !== '' ? $addr['name'] : $fallbackName),
            'phone' => $this->originPhone(),
            'address_line1' => ($addr['address'] ?? '') !== ''
                ? $addr['address'] : 'Warehouse',
            'city_locality' => $addr['city'] ?? '',
            'state_province' => $addr['state'] ?? '',
            'postal_code' => $addr['postcode'] ?? '',
            'country_code' => $addr['country'] ?? 'US',
            'address_residential_indicator' => $residential ? 'yes' : 'no',
        ];
    }

    /* ---------------- parcel quoting ---------------- */

    /** Returns [code => [name,cost,days,carrier]] or null on failure. */
    public function quoteParcel(array $packages, array $dest)
    {
        if ($this->cfgBool('DEMO_MODE')) {
            return $this->demoParcelRates($packages, $dest);
        }
        if ($this->cfg('API_MODE', 'v2') === 'classic') {
            return $this->classicParcel($packages, $dest);
        }
        $carrierIds = $this->discoverCarrierIds();
        if ($carrierIds === []) {
            if ($this->lastError === '') {
                $this->lastError = 'No connected ShipStation carriers found.';
            }
            return null;
        }
        $pkgs = [];
        foreach ($packages as $p) {
            $pkg = ['weight' => [
                'value' => round((float)$p['weight'], 2), 'unit' => 'pound']];
            if (($p['length'] ?? 0) > 0 && ($p['width'] ?? 0) > 0
                && ($p['height'] ?? 0) > 0) {
                $pkg['dimensions'] = [
                    'unit' => 'inch',
                    'length' => (float)$p['length'],
                    'width' => (float)$p['width'],
                    'height' => (float)$p['height'],
                ];
            }
            $pkgs[] = $pkg;
        }
        $shipment = [
            'validate_address' => 'no_validation',
            'ship_to' => $this->addressPayload(
                $dest, !empty($dest['residential']), 'Customer'),
            'confirmation' => $this->cfg('CONFIRMATION', 'none'),
            'packages' => $pkgs,
        ];
        $warehouseId = $this->cfg('WAREHOUSE_ID');
        if ($warehouseId !== '') {
            $shipment['warehouse_id'] = $warehouseId;
        } else {
            $origin = $this->origin();
            $shipment['ship_from'] = $this->addressPayload(
                $origin, false, $origin['name'] ?: 'Store');
        }
        $rateOptions = ['carrier_ids' => $carrierIds];
        $services = $this->cfgList('SERVICES');
        if ($services !== []) {
            $rateOptions['service_codes'] = $services;
        }
        $resp = $this->v2Request('POST', '/v2/rates', [
            'rate_options' => $rateOptions,
            'shipment' => $shipment,
        ]);
        $rows = $resp['rate_response']['rates'] ?? null;
        if (!is_array($rows)) {
            return null;
        }
        $rates = [];
        foreach ($rows as $row) {
            if (empty($row['service_code'])) {
                continue;
            }
            $cost = 0.0;
            foreach (['shipping_amount', 'insurance_amount',
                      'confirmation_amount', 'other_amount'] as $k) {
                $cost += (float)($row[$k]['amount'] ?? 0);
            }
            if ($cost <= 0) {
                continue;
            }
            $code = (string)$row['service_code'];
            if (!isset($rates[$code]) || $cost < $rates[$code]['cost']) {
                $rates[$code] = [
                    'name' => (string)($row['service_type'] ?? $code),
                    'cost' => round($cost, 2),
                    'days' => isset($row['delivery_days'])
                        ? (int)$row['delivery_days'] : null,
                    'carrier' => (string)($row['carrier_code'] ?? ''),
                ];
            }
        }
        return $rates;
    }

    private function classicParcel(array $packages, array $dest)
    {
        $key = $this->cfg('CLASSIC_API_KEY');
        $secret = $this->cfg('CLASSIC_API_SECRET');
        if ($key === '' || $secret === '') {
            $this->lastError = 'Classic API key/secret not entered.';
            return null;
        }
        $origin = $this->origin();
        $carriers = $this->cfgList('CARRIERS', 'ups, fedex, usps');
        $totals = [];
        foreach ($carriers as $carrier) {
            $carrierCode = $carrier === 'usps' ? 'stamps_com' : $carrier;
            if (!in_array($carrierCode, ['ups', 'fedex', 'stamps_com'], true)) {
                continue;
            }
            $perService = [];
            $failed = false;
            foreach ($packages as $package) {
                $payload = [
                    'carrierCode' => $carrierCode,
                    'serviceCode' => null,
                    'packageCode' => null,
                    'fromPostalCode' => $origin['postcode'],
                    'fromCity' => $origin['city'] ?: null,
                    'fromState' => $origin['state'] ?: null,
                    'toState' => ($dest['state'] ?? '') ?: null,
                    'toCountry' => $dest['country'] ?? 'US',
                    'toPostalCode' => $dest['postcode'] ?? '',
                    'toCity' => ($dest['city'] ?? '') ?: null,
                    'weight' => [
                        'value' => round((float)$package['weight'] * 16, 2),
                        'units' => 'ounces'],
                    'confirmation' => $this->cfg('CONFIRMATION', 'none'),
                    'residential' => !empty($dest['residential']),
                ];
                if (($package['length'] ?? 0) > 0) {
                    $payload['dimensions'] = [
                        'units' => 'inches',
                        'length' => (float)$package['length'],
                        'width' => (float)$package['width'],
                        'height' => (float)$package['height'],
                    ];
                }
                $ch = curl_init('https://ssapi.shipstation.com/shipments/getrates');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($payload),
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_USERPWD => $key . ':' . $secret,
                    CURLOPT_TIMEOUT => 20,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $body = curl_exec($ch);
                $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                $this->debugLog("classic getrates $carrierCode HTTP $status",
                    (string)$body);
                $rows = ($body !== false && $status >= 200 && $status < 300)
                    ? json_decode((string)$body, true) : null;
                if (!is_array($rows)) {
                    $failed = true;
                    break;
                }
                foreach ($rows as $row) {
                    if (empty($row['serviceCode'])) {
                        continue;
                    }
                    $code = (string)$row['serviceCode'];
                    if (!isset($perService[$code])) {
                        $perService[$code] = [
                            'name' => (string)($row['serviceName'] ?? $code),
                            'cost' => 0.0, 'packages' => 0,
                            'days' => null, 'carrier' => $carrier];
                    }
                    $perService[$code]['cost'] +=
                        (float)($row['shipmentCost'] ?? 0)
                        + (float)($row['otherCost'] ?? 0);
                    $perService[$code]['packages']++;
                }
            }
            if ($failed) {
                continue;
            }
            foreach ($perService as $code => $rate) {
                if ($rate['packages'] === count($packages) && $rate['cost'] > 0) {
                    unset($rate['packages']);
                    $rate['cost'] = round($rate['cost'], 2);
                    $totals[$code] = $rate;
                }
            }
        }
        return $totals === [] ? null : $totals;
    }

    /* ---------------- freight quoting ---------------- */

    private function snapFreightClass(string $class): string
    {
        $valid = ['50', '55', '60', '65', '70', '77.5', '85', '92.5', '100',
            '110', '125', '150', '175', '200', '250', '300', '400', '500'];
        $class = trim($class);
        return in_array($class, $valid, true) ? $class : '50';
    }

    /** Returns [code => [name,cost,days,carrier]] or null on failure. */
    public function quoteFreight(float $totalWeight, array $dest)
    {
        if (!$this->cfgBool('FREIGHT_ENABLED', true)) {
            return null;
        }
        if ($this->cfgBool('DEMO_MODE')) {
            return $this->demoFreightRates($totalWeight, $dest);
        }
        if ($this->cfg('API_MODE', 'v2') !== 'v2') {
            $this->lastError = 'Freight quoting needs v2 API mode.';
            return null;
        }
        $providerId = $this->discoverFreightProviderId();
        if ($providerId === '') {
            if ($this->lastError === '') {
                $this->lastError =
                    'No freight provider connected in ShipStation.';
            }
            return null;
        }
        $totalWeight = max(1.0, $totalWeight);
        $pallets = max(1, (int)ceil($totalWeight / 2000));
        $location = $this->cfg('FREIGHT_LOCATION', 'residential');
        if (!empty($dest['residential']) && $location === 'commercial') {
            $location = 'residential';
        }
        $origin = $this->origin();
        $payload = [
            'freight_provider_account_id' => $providerId,
            'ship_from' => [
                'company_name' => $origin['name'] ?: 'Store',
                'address_line1' => $origin['address'] ?: 'Warehouse',
                'city_locality' => $origin['city'],
                'state_province' => $origin['state'],
                'postal_code' => $origin['postcode'],
                'country_code' => $origin['country'],
                'location_type' => 'commercial',
            ],
            'ship_to' => [
                'city_locality' => $dest['city'] ?? '',
                'state_province' => $dest['state'] ?? '',
                'postal_code' => $dest['postcode'] ?? '',
                'country_code' => $dest['country'] ?? 'US',
                'location_type' => [
                    'residential' => 'residential',
                    'commercial' => 'commercial',
                    'commercial_dock' => 'commercial',
                    'construction' => 'construction',
                    'terminal' => 'carrier_terminal',
                ][$location] ?? 'residential',
            ],
            'handling_units' => [[
                'type' => 'pallet',
                'quantity' => $pallets,
                'length' => (float)$this->cfg('PALLET_LENGTH', '48'),
                'width' => (float)$this->cfg('PALLET_WIDTH', '40'),
                'height' => (float)$this->cfg('PALLET_HEIGHT', '48'),
                'dimension_unit' => 'inch',
                'stackable' => false,
                'commodities' => [[
                    'description' => 'General merchandise',
                    'quantity' => $pallets,
                    'weight' => round($totalWeight / $pallets, 2),
                    'weight_unit' => 'pound',
                    'packaging_type' => 'carton',
                    'freight_class' => $this->snapFreightClass(
                        $this->cfg('FREIGHT_CLASS', '50')),
                ]],
            ]],
            'accessorials' => [
                'liftgate_delivery' => $this->cfgBool('FREIGHT_LIFTGATE', true)
                    && !in_array($location, ['commercial_dock', 'terminal'], true),
                'notify_before_delivery' => $this->cfgBool('FREIGHT_NOTIFY', true),
                'residential_delivery' => $location === 'residential',
                'construction_site_delivery' => $location === 'construction',
                'hold_at_terminal' => $location === 'terminal',
                'inside_delivery' => false,
                'protection_from_cold' => false,
            ],
        ];
        $resp = $this->v2Request('POST', '/v2/freight/quotes', $payload);
        $quotes = $resp['quotes'] ?? null;
        if (!is_array($quotes)) {
            return null;
        }
        $rates = [];
        foreach ($quotes as $q) {
            $cost = (float)($q['total_charges'] ?? 0);
            if ($cost <= 0) {
                continue;
            }
            $carrier = (string)($q['carrier_name'] ?? 'Freight');
            $code = 'freight' . strtolower((string)preg_replace(
                '/[^a-z0-9]+/i', '', $carrier . ($q['service_name'] ?? '')));
            if (!isset($rates[$code]) || $cost < $rates[$code]['cost']) {
                $rates[$code] = [
                    'name' => 'Freight - ' . $carrier
                        . (!empty($q['service_name'])
                            ? ' ' . $q['service_name'] : ''),
                    'cost' => round($cost, 2),
                    'days' => isset($q['transit_days'])
                        ? (int)$q['transit_days'] : null,
                    'carrier' => (string)($q['carrier_scac'] ?? ''),
                ];
            }
        }
        return $rates;
    }

    /* ---------------- demo rates ---------------- */

    private function demoParcelRates(array $packages, array $dest): array
    {
        $weight = 0.0;
        foreach ($packages as $p) {
            $weight += (float)$p['weight'];
        }
        $base = 8.50 + max(0.0, $weight - 1) * 0.85;
        return [
            'demo_ground' => [
                'name' => 'Demo Ground (sample rate)',
                'cost' => round($base, 2), 'days' => 4, 'carrier' => 'demo'],
            'demo_express' => [
                'name' => 'Demo Express (sample rate)',
                'cost' => round($base * 2.4, 2), 'days' => 2, 'carrier' => 'demo'],
        ];
    }

    private function demoFreightRates(float $totalWeight, array $dest): array
    {
        $cost = 180.0 + max(0.0, $totalWeight - 150) * 0.55;
        return [
            'demofreight' => [
                'name' => 'Freight - Demo Carrier (sample rate)',
                'cost' => round($cost, 2), 'days' => 5, 'carrier' => 'demo'],
        ];
    }

    /* ---------------- checkout quote ---------------- */

    public function quote($method = '')
    {
        global $order, $shipping_weight, $total_weight;
        $dest = $this->destination();

        // Zone restriction, standard Zen Cart pattern.
        $zoneId = (int)$this->cfg('ZONE', '0');
        if ($zoneId > 0) {
            global $db;
            $check = $db->Execute(
                "SELECT zone_id FROM " . TABLE_ZONES_TO_GEO_ZONES .
                " WHERE geo_zone_id = " . $zoneId .
                " AND zone_country_id = " .
                (int)($order->delivery['country']['id'] ?? 0) .
                " ORDER BY zone_id");
            $inZone = false;
            while (!$check->EOF) {
                if ((int)$check->fields['zone_id'] < 1
                    || (int)$check->fields['zone_id']
                        === (int)($order->delivery['zone_id'] ?? 0)) {
                    $inZone = true;
                    break;
                }
                $check->MoveNext();
            }
            if (!$inZone) {
                return false;
            }
        }

        $weight = max(0.1, (float)($shipping_weight ?? $total_weight ?? 0));
        $mode = $this->cfg('FREIGHT_MODE', 'auto');
        $freightMin = max(0.0, (float)$this->cfg('FREIGHT_MIN_WEIGHT', '150'));
        $freightOn = $this->cfgBool('FREIGHT_ENABLED', true)
            && $mode !== 'parcel';
        $wantFreight = $freightOn && ($mode === 'freight' || $mode === 'both'
            || ($mode === 'auto' && $weight >= $freightMin));
        $wantParcel = $mode !== 'freight'
            && !($mode === 'auto' && $wantFreight);

        $methods = [];
        $markup = (float)$this->cfg('MARKUP_PERCENT', '0');
        $handling = (float)$this->cfg('HANDLING_FEE', '0');
        $adjust = static function (float $cost) use ($markup, $handling): float {
            return round($cost * (1 + $markup / 100) + $handling, 2);
        };

        $freeOver = (float)$this->cfg('FREE_OVER', '0');
        $subtotal = (float)($order->info['subtotal'] ?? 0);
        if ($wantParcel && $freeOver > 0 && $subtotal >= $freeOver) {
            $methods[] = [
                'id' => 'freeparcel',
                'title' => defined('MODULE_SHIPPING_ZENXSSRATES_TEXT_FREE')
                    ? MODULE_SHIPPING_ZENXSSRATES_TEXT_FREE
                    : 'Free Shipping',
                'cost' => 0.0,
            ];
            $wantParcel = false;
        }

        if ($wantParcel) {
            $rates = $this->quoteParcel($this->buildPackages($weight), $dest);
            foreach (($rates ?? []) as $code => $rate) {
                $methods[] = [
                    'id' => $code,
                    'title' => $rate['name']
                        . (!empty($rate['days'])
                            ? ' (' . (int)$rate['days'] . ' business days)' : ''),
                    'cost' => $adjust((float)$rate['cost']),
                ];
            }
        }
        if ($wantFreight) {
            $rates = $this->quoteFreight($weight, $dest);
            foreach (($rates ?? []) as $code => $rate) {
                $methods[] = [
                    'id' => $code,
                    'title' => $rate['name']
                        . (!empty($rate['days'])
                            ? ' (' . (int)$rate['days'] . ' business days)' : ''),
                    'cost' => $adjust((float)$rate['cost']),
                ];
            }
        }

        if ($methods === []) {
            $this->quotes = [
                'id' => $this->code,
                'module' => $this->title,
                'error' => defined('MODULE_SHIPPING_ZENXSSRATES_TEXT_ERROR')
                    ? MODULE_SHIPPING_ZENXSSRATES_TEXT_ERROR
                    : 'Shipping rates are unavailable right now.',
            ];
            return $this->quotes;
        }

        usort($methods, static fn($a, $b) => $a['cost'] <=> $b['cost']);
        if ($method !== '' && $method !== null) {
            $methods = array_values(array_filter(
                $methods, static fn($m) => $m['id'] === $method));
            if ($methods === []) {
                return false;
            }
        }

        $this->quotes = [
            'id' => $this->code,
            'module' => $this->cfgBool('DEMO_MODE')
                ? $this->title . ' (Demo)' : $this->title,
            'methods' => $methods,
            'tax' => $this->tax_class > 0
                ? zen_get_tax_rate($this->tax_class,
                    $order->delivery['country']['id'] ?? 0,
                    $order->delivery['zone_id'] ?? 0)
                : 0,
        ];
        return $this->quotes;
    }
}
