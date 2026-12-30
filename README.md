# zenX ShipStation Rates v1.0.1

Standalone ShipStation quoting for Zen Cart 2.0.0–2.2.3: live
parcel rates (UPS, FedEx, USPS and any carrier connected in
ShipStation) plus LTL freight quotes through a freight provider
connected in ShipStation. Quote only — labels and freight are
booked in ShipStation.

A ShipStation account owned by the store is required for live
rates; freight also needs a connected freight provider. Demo Mode
shows labelled sample rates with no account.

See INSTRUCTIONS.md for install, connection, and testing steps.

## Changelog

- v1.0.0 (2026-12-23): initial release. API v2 parcel + freight,
  classic parcel fallback, demo mode, ship-from address or
  ShipStation warehouse, carrier/service allowlists, freight
  minimum weight and delivery-location accessorials,
  markup/handling, free parcel shipping threshold, Tools
  connection check + test quote. Installer copies the shipping
  module into the webroot on Zen Cart 2.0.0/2.0.1.

GPL-2.0. ShipStation is a trademark of its owner; not affiliated
with or endorsed by ShipStation.


## v1.0.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
