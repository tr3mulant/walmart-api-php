# One client generated from the US specs; CA only through Global APIs

v1.0.0 generates a single Marketplace client from Walmart's full US registry specs and uses it for every market, selecting the market at runtime with the `WM_MARKET` and `WM_GLOBAL_VERSION: 3.1` headers. Legacy Canada (`/v3/ca/*`, XML payloads, certificate signing) is dropped, along with the CA XML patch and the `Configuration::sign()` seam. The SDK keeps no CA specs. A reader will expect CA code generated from CA specs. We don't because:
- Walmart is retiring legacy CA. It "will be decommissioned", and certificate auth "is no longer supported" (Global What's New, Jan 2026), though no date is set.
- Its replacement, the Global Marketplace APIs, uses the same `/v3/...` paths as US with OAuth and JSON only. Walmart's FAQ calls it "backward compatible with the current US APIs".
- The Global specs aren't published as files (the ReadMe registry returns not found for all 19 uuids tested). They exist only as one-operation specs embedded in reference pages.
- On the 6 operations our consumers use, Global matches US on paths and operationIds and differs by at most one response field.

Evidence: [Trunk and regeneration strategy](https://github.com/tr3mulant/walmart-api-php/issues/10), `research/regen-pipeline` branch.

## Considered Options

- **Keep legacy CA alongside**: it still works until Walmart announces a date. Rejected: it means carrying certificate signing, XML deserialization and a second spec set into a new major version for an API with a published retirement.
- **Stitch Global specs from the per-op reference pages**: more literal. Rejected: it means scraping one page per operation, through undocumented page internals, for differences `prep.php` can patch in a few lines.

## Consequences

- Global-only differences live in `prep.php`: the `MP_ITEM_INTL` feedType, and `updateBulkInventory`'s operationId and `shipNode`. When Global and US diverge further, they go there too; if they diverge structurally, revisit this ADR.
- A CA consumer can't adopt v1.0.0 until it is re-onboarded with Global CA credentials (existing CA keys can't be reused).
- Restoring legacy CA later means bringing back signing, XML handling and a CA spec set: effectively a new feature, not a revert.
