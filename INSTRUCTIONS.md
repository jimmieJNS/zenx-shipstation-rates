# zenX ShipStation Rates — Instructions

Standalone ShipStation quoting for Zen Cart: live **parcel rates**
(UPS, FedEx, USPS and any other carrier connected in ShipStation)
plus **LTL freight quotes** through a freight provider connected in
ShipStation (for example Worldwide Express). That is all it does —
it quotes. It never buys labels, books freight, or tracks
shipments; that happens in ShipStation.

**A ShipStation account owned by your store is required for live
rates.** Freight also needs a freight provider connected in
ShipStation. Demo Mode shows labelled sample rates with no account.

Requirements: Zen Cart 2.0.0–2.2.3, PHP 8.0+, cURL.

## Install

1. Upload the plugin folder so it sits at
   `zc_plugins/ZenxShipStationRates/v1.0.2/` in your Zen Cart root
   (the zip already contains that layout — unzip it into
   `zc_plugins/`), then install it in
   **Admin > Modules > Plugin Manager**.
   On Zen Cart 2.0.0/2.0.1 (no encapsulated module discovery) the
   installer also copies the shipping module files into the
   webroot; they are removed again on uninstall.
2. **Modules > Shipping**: install **zenX ShipStation Rates**.
   It ships disabled with blank credentials.

## Connect ShipStation

1. In ShipStation, connect your parcel carriers:
   **Settings > Shipping > Carriers**. For freight, connect a
   freight provider on the **Your Freight Providers** tab
   (for example Worldwide Express — enter the client ID and
   secret your provider gave you there, in ShipStation, not in
   Zen Cart).
2. Generate an API key: **ShipStation > Settings > Account >
   API Settings > API Version V2 > Generate API Key**.
3. In the Zen Cart module settings, paste the key into
   **ShipStation v2 API Key** and fill in the ship-from
   name/address/city/state/ZIP (or set a ShipStation Warehouse ID
   to rate parcel from a warehouse instead).

Classic mode instead uses a legacy ShipStation API key + secret
and quotes parcel only, from the store origin. Freight needs v2.

## Test before enabling

**Tools > zenX ShipStation Rates**:

- **Connection** lists the carriers and freight providers
  ShipStation reports for your key.
- **Test a Quote** rates a parcel or a freight shipment to any
  city/state/ZIP.

No account yet? Turn on **Demo Mode** in the module settings to
see labelled sample rates at checkout. Never leave demo mode on
in a live store.

## How quoting works

- **Auto mode (default):** carts under the Freight Minimum Weight
  (default 150 lb) quote parcel; at/over it they quote freight.
  Settings can force parcel only, freight only, or both side by
  side.
- **Parcel:** ShipStation API v2 rates from your connected
  carriers, cheapest first. Limit carriers with *Parcel Carriers
  to Quote*, services with *Service Codes to Offer*. Heavy carts
  split into packages at *Max Package Weight*. Product dimensions
  (`products_length/width/height`) are used when present,
  otherwise the default package dimensions.
- **Freight:** ShipStation v2 freight quotes from your connected
  provider, pallet handling unit (default 48×40×48 in, one pallet
  per 2,000 lb), default freight class 50, liftgate/notify/
  residential accessorials per settings. Set *Freight Delivery
  Location* to commercial, commercial with dock, construction
  site, or carrier-terminal pickup if that is how you deliver.
- **Markup Percent** and **Handling Fee** adjust every rate.
  **Free Parcel Shipping Over** makes parcel free at/over a cart
  subtotal (freight is never free through that setting).
- Method titles are plain text (service + transit days), so order
  emails and admin stay clean.

## Uninstall

1. Modules > Shipping: remove **zenX ShipStation Rates**
   (deletes its settings, API key included).
2. Modules > Plugin Manager: uninstall the plugin (removes the
   Tools page and any webroot copies made on Zen Cart 2.0.x).

The plugin creates no tables and no product columns, so nothing
else is left behind.

## Disclosure

Besides your store, the only outbound calls are to ShipStation
(`api.shipstation.com`, or `ssapi.shipstation.com` in classic
mode) to fetch rates, carriers, and freight providers. Demo Mode
makes no calls at all. Nothing is reported to the plugin author.

GPL-2.0. ShipStation is a trademark of its owner; this plugin is
not affiliated with or endorsed by ShipStation.

## Freight Rate Type: retail vs commercial (freight only)

**Freight Rate Type (Retail / Commercial)** applies to LTL freight
only. Parcel carriers keep their existing account/list rate setting.

- **commercial** = negotiated/aggressive freight pricing (for
  example a Worldwide Express commercial account).
- **retail** = standard freight pricing.

The price itself comes from the freight provider account connected
in ShipStation, so this setting chooses **which connected account
quotes**. Connect both accounts in ShipStation (Settings > Shipping
> Carriers > Your Freight Providers), then enter each account ID in
the matching **Commercial Freight Provider Account ID** / **Retail
Freight Provider Account ID** setting. A blank ID falls back to the
Freight Provider Account ID field, then to the first connected
provider - so with only one provider connected, changing the setting
alone does not change the price. This is not the delivery location:
residential vs commercial address is set separately.


## v1.0.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
