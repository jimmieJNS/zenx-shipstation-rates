<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * Tools > zenX ShipStation Rates: connection check + test quote.
 * Settings live in Modules > Shipping > zenX ShipStation Rates.
 * @license GNU General Public License v2.0
 */
require 'includes/application_top.php';

function zenx_ssr_e($value): string
{
    return htmlspecialchars(
        is_scalar($value) ? (string)$value : '', ENT_QUOTES, 'UTF-8');
}

function zenx_ssr_module(): ?zenxssrates
{
    if (!class_exists('zenxssrates')) {
        $file = dirname(__DIR__)
            . '/catalog/includes/modules/shipping/zenxssrates.php';
        if (!is_file($file)) {
            return null;
        }
        require_once $file;
    }
    return new zenxssrates();
}

$tab = isset($_GET['tab']) && is_scalar($_GET['tab'])
    ? (string)$_GET['tab'] : 'test';
if (!in_array($tab, ['test', 'connection', 'instructions'], true)) {
    $tab = 'test';
}

$result = null;
$connection = null;
$form = [
    'weight' => '5', 'length' => '12', 'width' => '12', 'height' => '12',
    'city' => '', 'state' => '', 'postcode' => '', 'country' => 'US',
    'kind' => 'parcel',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionToken = is_scalar($_SESSION['securityToken'] ?? null)
        ? (string)$_SESSION['securityToken'] : '';
    if ($sessionToken === '' || !isset($_POST['securityToken'])
        || !is_scalar($_POST['securityToken'])
        || !hash_equals($sessionToken, (string)$_POST['securityToken'])) {
        $messageStack->add_session(
            'Security token mismatch; please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_SHIPSTATION_RATES));
    }
    foreach ($form as $key => $default) {
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
            $form[$key] = trim(html_entity_decode(
                (string)$_POST[$key], ENT_QUOTES, 'UTF-8'));
        }
    }
    $module = zenx_ssr_module();
    if ($module === null) {
        $messageStack->add('Shipping module file not found.', 'error');
    } elseif (($_POST['action'] ?? '') === 'connection') {
        $tab = 'connection';
        $connection = $module->connectionInfo();
    } else {
        $tab = 'test';
        $dest = [
            'name' => 'Test Customer', 'company' => '', 'address' => '',
            'city' => $form['city'], 'state' => strtoupper($form['state']),
            'postcode' => $form['postcode'],
            'country' => strtoupper($form['country'] ?: 'US'),
            'residential' => $module->cfgBool('RESIDENTIAL', true),
        ];
        $weight = max(0.1, (float)$form['weight']);
        if ($form['kind'] === 'freight') {
            $result = $module->quoteFreight($weight, $dest);
        } else {
            $result = $module->quoteParcel([[
                'weight' => $weight,
                'length' => max(0.0, (float)$form['length']),
                'width' => max(0.0, (float)$form['width']),
                'height' => max(0.0, (float)$form['height']),
            ]], $dest);
        }
        if ($result === null || $result === []) {
            $messageStack->add(
                'No rates returned. ' . $module->lastError()
                . ' Check the API key, ship-from address, and that'
                . ' carriers / a freight provider are connected in'
                . ' ShipStation. Demo Mode (module settings) shows'
                . ' sample rates with no account.',
                'error');
        }
    }
}

$module = zenx_ssr_module();
$demo = $module !== null && $module->cfgBool('DEMO_MODE');
$enabled = $module !== null && $module->enabled;
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-ssr-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}
.zenx-ssr-tabs a{padding:8px 16px;border:1px solid #888;border-radius:999px;text-decoration:none}
.zenx-ssr-tabs a.active{font-weight:700;border-width:2px}
.zenx-ssr-card{border:1px solid #888;border-radius:12px;padding:16px;margin:12px 0;max-width:860px}
.zenx-ssr-row{display:flex;gap:12px;align-items:center;margin:8px 0;flex-wrap:wrap}
.zenx-ssr-row label{min-width:190px;font-weight:600}
.zenx-ssr-row input,.zenx-ssr-row select{padding:6px 8px}
.zenx-ssr-table{border-collapse:collapse;width:100%}
.zenx-ssr-table th,.zenx-ssr-table td{border:1px solid #888;padding:6px 10px;text-align:left}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>zenX ShipStation Rates</h1>
<p>Standalone ShipStation quoting: parcel rates plus LTL freight,
quoted from your own ShipStation account. Quote only — labels and
freight are booked in ShipStation.
Module is currently <strong><?php echo $enabled ? 'enabled' : 'disabled'; ?></strong><?php
echo $demo ? ' and in <strong>Demo Mode</strong> (sample rates)' : ''; ?>.
Settings: Modules &gt; Shipping &gt; zenX ShipStation Rates.</p>

<nav class="zenx-ssr-tabs">
<?php foreach (['test' => 'Test a Quote', 'connection' => 'Connection',
                'instructions' => 'Instructions'] as $key => $label): ?>
<a class="<?php echo $tab === $key ? 'active' : ''; ?>"
   href="<?php echo zen_href_link(FILENAME_ZENX_SHIPSTATION_RATES, 'tab=' . $key); ?>"><?php
   echo zenx_ssr_e($label); ?></a>
<?php endforeach; ?>
</nav>

<?php if ($tab === 'test'): ?>
<div class="zenx-ssr-card">
<h2>Test a Quote</h2>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_SHIPSTATION_RATES, 'tab=test'); ?>">
<input type="hidden" name="securityToken" value="<?php echo zenx_ssr_e($_SESSION['securityToken'] ?? ''); ?>">
<input type="hidden" name="action" value="quote">
<div class="zenx-ssr-row"><label for="kind">Quote type</label>
<select id="kind" name="kind">
<option value="parcel"<?php echo $form['kind'] === 'parcel' ? ' selected' : ''; ?>>Parcel</option>
<option value="freight"<?php echo $form['kind'] === 'freight' ? ' selected' : ''; ?>>Freight (LTL)</option>
</select></div>
<div class="zenx-ssr-row"><label for="weight">Weight (lb)</label>
<input id="weight" name="weight" type="number" step="0.1" min="0.1" value="<?php echo zenx_ssr_e($form['weight']); ?>"></div>
<div class="zenx-ssr-row"><label>Package L × W × H (in, parcel)</label>
<input name="length" type="number" step="0.1" min="0" value="<?php echo zenx_ssr_e($form['length']); ?>" size="5">
<input name="width" type="number" step="0.1" min="0" value="<?php echo zenx_ssr_e($form['width']); ?>" size="5">
<input name="height" type="number" step="0.1" min="0" value="<?php echo zenx_ssr_e($form['height']); ?>" size="5"></div>
<div class="zenx-ssr-row"><label for="city">Destination city</label>
<input id="city" name="city" value="<?php echo zenx_ssr_e($form['city']); ?>"></div>
<div class="zenx-ssr-row"><label for="state">Destination state</label>
<input id="state" name="state" value="<?php echo zenx_ssr_e($form['state']); ?>" size="4"></div>
<div class="zenx-ssr-row"><label for="postcode">Destination ZIP</label>
<input id="postcode" name="postcode" value="<?php echo zenx_ssr_e($form['postcode']); ?>"></div>
<div class="zenx-ssr-row"><label for="country">Destination country</label>
<input id="country" name="country" value="<?php echo zenx_ssr_e($form['country']); ?>" size="4"></div>
<div class="zenx-ssr-row"><button type="submit" class="btn btn-primary">Get Rates</button></div>
</form>
<?php if (is_array($result) && $result !== []): ?>
<table class="zenx-ssr-table">
<tr><th>Service</th><th>Cost</th><th>Transit</th></tr>
<?php foreach ($result as $rate): ?>
<tr><td><?php echo zenx_ssr_e($rate['name']); ?></td>
<td>$<?php echo number_format((float)$rate['cost'], 2); ?></td>
<td><?php echo !empty($rate['days'])
    ? (int)$rate['days'] . ' business days' : '—'; ?></td></tr>
<?php endforeach; ?>
</table>
<p>Raw ShipStation cost shown; checkout adds your markup/handling settings.</p>
<?php endif; ?>
</div>

<?php elseif ($tab === 'connection'): ?>
<div class="zenx-ssr-card">
<h2>Connection Check</h2>
<p>Lists the parcel carriers and freight providers ShipStation
reports for your API key. Names only — keys are never shown.</p>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_SHIPSTATION_RATES, 'tab=connection'); ?>">
<input type="hidden" name="securityToken" value="<?php echo zenx_ssr_e($_SESSION['securityToken'] ?? ''); ?>">
<input type="hidden" name="action" value="connection">
<button type="submit" class="btn btn-primary">Check Connection</button>
</form>
<?php if (is_array($connection)): ?>
<?php if (($connection['error'] ?? '') !== ''): ?>
<p><strong><?php echo zenx_ssr_e($connection['error']); ?></strong></p>
<?php endif; ?>
<h3>Parcel carriers</h3>
<?php if ($connection['carriers'] === []): ?>
<p>None reported. Connect carriers in ShipStation
(Settings &gt; Shipping &gt; Carriers), then check again.</p>
<?php else: ?>
<ul><?php foreach ($connection['carriers'] as $name): ?>
<li><?php echo zenx_ssr_e($name); ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<h3>Freight providers</h3>
<?php if ($connection['freight_providers'] === []): ?>
<p>None reported. Connect a freight provider in ShipStation
(Settings &gt; Shipping &gt; Carriers &gt; Your Freight Providers)
to quote LTL freight.</p>
<?php else: ?>
<ul><?php foreach ($connection['freight_providers'] as $name): ?>
<li><?php echo zenx_ssr_e($name); ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php endif; ?>
</div>

<?php else: ?>
<div class="zenx-ssr-card">
<h2>Instructions</h2>
<ol>
<li>In ShipStation, connect your parcel carriers
(Settings &gt; Shipping &gt; Carriers) and, for freight, a freight
provider (Your Freight Providers tab).</li>
<li>ShipStation &gt; Settings &gt; Account &gt; API Settings &gt;
API Version V2 &gt; Generate API Key.</li>
<li>Zen Cart Modules &gt; Shipping: install
<strong>zenX ShipStation Rates</strong>, paste the v2 API key, and
fill in the ship-from name/address/city/state/ZIP.</li>
<li>Use <strong>Test a Quote</strong> above: a light parcel and a
freight shipment (150 lb+ in auto mode). No account yet? Turn on
Demo Mode in the module settings to see sample rates.</li>
<li>Enable the module. Checkout quotes parcel under the freight
minimum weight and freight at/over it (changeable in settings).</li>
</ol>
<p>Quote only: this plugin never buys labels or books freight.
Book shipments in ShipStation. Full instructions are in the
package INSTRUCTIONS.md.</p>
</div>
<?php endif; ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
