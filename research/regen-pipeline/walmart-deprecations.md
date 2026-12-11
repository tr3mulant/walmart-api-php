# Walmart Marketplace API deprecations (US + CA): research notes

Fetched 2026-12-11. Sources are listed by number at the end. All quotes are verbatim page text, with whitespace collapsed.
Items marked UNVERIFIED have no primary source.

## 1. Published deprecations, sunsets and removals

### 1a. US deprecation guide lifecycle table [S1]
The guide was added 2026-03-18 per the changelog [S2]: "Added a new API deprecation guide that defines legacy, deprecated, and sunset statuses".

| API | Status | Replacement | Status date | Sunset |
|---|---|---|---|---|
| Refunds Performance Metrics (`GET /v3/insights/performance/refunds/summary`) | Deprecated | Returns / Item Not Received metrics | 2026-03-26 | **2027-03-27** |
| Refunds Performance Report (`.../refunds/report`) | Deprecated | Returns / INR reports | 2026-03-26 | **2027-03-27** |
| Create / Get / Confirm / Cancel carrier rate quote, Print carrier label (WFS inbound, `/v3/fulfillment/carrier-rate-quote*`, `/carrier-label/*`) | Legacy | "(New)" Preferred Carrier booking/label APIs | 2026-02-06 | **2027-02-06** |
| Price management | Deprecated | Pricing and promotions API (New) | 2025-10-24 | "2026" (no day given) |
| WFS inventory (`GET /v3/fulfillment/inventory`) | Legacy | WFS inventory (New) `GET /v3/wfs/inventory` | 2025-09-03 | "2026" on the US page; **"March 03, 2026"** on the Global copy of the guide [S3] |
| `GET /v3/insights/prosellerbadge` | Sunset | none | 2024-12-13 | 2025-08-13 |
| `GET /v3/insights/items/trending` | Sunset | none | 2024-10-12 | 2025-03-31 |

The guide says: "A deprecated API includes a published deprecation date and sunset date." It also says: "Deprecation status is published in documentation and communicated through API response headers." The header name is not documented (UNVERIFIED).

Price management page [S4]: "These Price Management APIs are deprecated and will be removed in 2026 (more information to come)." The US spec marks `POST /v3/feeds` "Update bulk prices (Legacy)" and `POST /v3/cppreference` "Set up CAP SKU All (Legacy)" [S20].
WFS inventory page [S5]: "This API is being deprecated and will be removed in 2026 (more information to come)." It is the only operation in the current US specs with `deprecated: true` [S20].

### 1b. US "What's New" deprecation notices [S6]
- **Item spec 4.x**, 2025-08-31 [S7]: "The Marketplace Item team will be deprecating the Item spec sheet 4.x on August 31st, 2025 ... we recommend refraining from submitting item setup and item maintenance feed types using the 4.x spec." The current spec table lists only 5.0.x versions for MP_ITEM, MP_MAINTENANCE, MP_WFS_ITEM and OMNI_WFS. MP_ITEM_MATCH lists 4.2 as "Previous Version" [S8].
- **Legacy `item` feedType removed**, 2025-09-17 [S2/Sep-17-2025]: "Removed enum value 'item' from query request parameter feedType in POST /v3/feeds."
- **TLS 1.0/1.1**, 2025-08-05 [S9]: "TLS versions 1.0 and 1.1 are deprecated on Aug 5th, 2025 ... update their implementations to TLS 1.2 or 1.3." Weak ciphers are blocked.
- **CPpreference (price incentives)** [S10]: "The CPpreference endpoint will be replaced by the WPpreference endpoint. The CPpreference endpoint will be sunset after December 30th, 2025."
- **Simplified Shipping Settings (SSS) v1**, deprecated 2026-08-04 [S11]: "The Simplified Shipping Settings endpoints will be deprecated on August 4, 2026 ... migrate to the new SSS 2.0 endpoints launching on August 31, 2026". No sunset date is given. Affected: Update FC level SSS, Update SSS, Create SSS, Bulk item migration for SSS, and Get SSS.
- **Top Trending Items**, sunset after 2025-03-31 (see 1a).
- **Seller Performance Refunds APIs**, 2026-03-26 (see 1a).
- **Automotive product types**, 2026-10-21 [S12]: "Starting with the January 2027 item specification, these product types will be omitted from new specification versions. Earlier supported 5.x item specifications will continue to accept them". 13 product types are affected.

### 1c. US changelog: removals and breaking changes, 2025-01 to 2026-12 [S2]
The changelog starts in January 2025. Nothing earlier was found.
- 2025-03-28: "REMOVED the API path without deprecation in the endpoint GET /v3/insights/items/trending"
- 2025-06-19: "REMOVED the Authorization request header from the endpoint GET /v3/returns" (also `/v3/returns/cursor` and refund)
- 2025-08-06: "REMOVED the API path GET /v3/report/wfs/inventory-reconciliation-report without deprecation". Replacement: `GET /v3/report/wfs/inventoryReconciliationReport`
- 2025-08-13: "REMOVED the API path GET /v3/insights/prosellerbadge due to deprecation"
- 2025-10-22: removed `/v4/fulfillment/*` label, booking and quote endpoints "without deprecation". Replaced by `/v3/fulfillment/*`.
- 2025-10-28: "Deprecated response fields riskLevel and standard. Removal date will follow the API deprecation policy." (Seller Performance)
- 2025-12-30: "Removed endpoint GET /v3/wfs/recommendation/shipment-quantity without deprecation." Replaced by POST on the same path.
- 2026-05-07: Breaking change to the `GET /v3/items/walmart/search` 200 schema (now oneOf). `items` removed.
- 2026-05-14: required header `WM_SANDBOX` added to `/simulations/*`. Optional `WM_SANDBOX` added to `/v3/inventory`, `/v3/inventories*` and `/v3/settings/shipping/shipnodes`.
- 2026-06-25: Breaking change to `GET /v3/items` variantGroupInfo: removed groupingAttributes, isPrimary and primary.
- **2026-08-31 (XML)**: "Updated POST /v3/price response (200). Changes include: - Removed media type application/xml". Applies to both the Price and Promotions entries.
- 2026-09-15 / 2026-10-29: report types FITMENT_ACES_COVERAGE, FITMENT_MISSING_ATTR and CPA removed from `/v3/reports/*`.
- 2026-11-02: "Removed the application/problem+json media type from non-success responses ... in: GET /v3/orders ..." Also breaking: shipping request now requires `orderLines` and `orderShipment` was removed.

### 1d. Auth
- US Delegated Access was already known and is out of scope.
- CA signature (digital certificate) auth: see section 2. There is a conflicting statement.

### 1e. XML (US)
No blanket XML sunset was found. Removals so far are per endpoint: `POST /v3/price` (2026-08-31) and the legacy `item` feedType (2025-09-17). The current US specs still list `application/xml` responses for `GET /v3/items/{id}`, `GET /v3/inventory`, `GET /v3/feeds/{feedId}` and `POST /v3/feeds` (itemBulkUploads) [S20]. The bulk inventory guide still says: "Spec 1.4. JSON or XML" for `feedType=inventory` [S13].

## 2. CA "Global Marketplace APIs"

**What they are** [S14]: "Walmart Marketplace Global APIs provide a unified integration framework for sellers and approved Solution Providers operating in Canada, Mexico, and Chile ... United States integrations remain separate." Benefits listed: "OAuth based authentication", "JSON request and response payloads". The page also says: "Canada legacy APIs use certificate-based authentication, which is being replaced by OAuth based authentication." And: "Global APIs use JSON request and response payloads instead of XML." And: "Complete migration before legacy APIs are retired."

**Paths and headers**: Global APIs use the same `/v3/...` paths as US, with no `/ca/`, plus market headers. FAQ [S15]: "Use the same Global Marketplace API endpoint. Include the appropriate market code in the WM_MARKET header (for example, ca for Canada). Use Global API version 3.1 in the WM_GLOBAL_VERSION header." Required headers: `WM_SEC.ACCESS_TOKEN`, `WM_QOS.CORRELATION_ID`, `WM_SVC.NAME`, `WM_MARKET` (us/ca/mx/cl) and `WM_GLOBAL_VERSION` (3.1). The embedded OAS on the Global reference pages confirms this: `GET /v3/inventory` responds `application/json` only and has `WM_MARKET` enum `["us","ca","mx","cl"]` and `WM_GLOBAL_VERSION` enum `["3.1"]` [S16]. The FAQ also claims: "Are the Global APIs backward compatible with the current US APIs? Yes." Credentials: "Can existing API credentials be reused? No. New API keys must be generated in the Developer Portal".

**Separate ReadMe project**: "Global Marketplace (Unified Content)", subpath `/global-marketplace`, docs at https://developer.walmart.com/global-marketplace [S16]. Its `apiRegistries` uuids, taken from `/global-marketplace/reference/*`:
assortment-recommendations-overview 44ehv53omvptyzsa, authentication-authorization-management rxb9jhmmp805xk, disputes-management 1kbp1qmmtpcqfq, feed-management 1ll8566gmsf4p4qs, fulfillment-management 13jlxk7amv614oyc, insights-management 5av1ymug1qz1q, inventory-management omkea35mns1glkm, item-management 7pepjgcqmt1ykhr5, lag-time 1eoi9j2dnmhav9jpz, on-request-report-management kiamdffamvsfopl1, order-management 2ew279o4omwty6e9i, price-management g8a11hmvqxyz6o, promotion-management 133wvtgbmoaym2sg, return-management b8xzqtgumovn59in, reviews-acceleration 4tpx2nbmruw4mcg, seo-marketing-overview f7uzin1wmfedp1ut, settings-management 1hmzckkmshvrmuq, ship-with-walmart 3sdug2tmtc3mrh4, simplified-shipping-settings-management f7uzin2imfedqb7g, utilities-management 1p6ir2dmfedr1yp, notifications-management 2pkj0p60mqtwfz7x, recommendations-api 22eck1ymr9icza7, walmart 1zyy002pmho3lu4c, payments 1w7y66cmv5fowt0, claims rjvaoimllgkblo, simulations-api 3bwxdh6fmlzlhlgn, advertising a7b61ufmtvv37y8, richMedia 52yugymwduklco.
**Important: all 19 of these that I tested return `REGISTRY_NOTFOUND` from `dash.readme.com/api/v1/api-registry/<uuid>`. The public registry does not serve the Global specs.** Each `/global-marketplace/reference/<slug>` page does embed a one-operation OAS document. A spec refresh would have to scrape the reference pages one operation at a time, or get the specs some other way.

The legacy CA project (`/ca-marketplace`) registries are still public and still legacy. Examples: inventory-management g12drqumhasxhm1 (`/v3/ca/inventory`, `application/xml`, `WM_SEC.AUTH_SIGNATURE`) and feed-management fa1xmfeiu10e. The full CA list: assortment-recommendations 5raniumlgxopvg, feed-management fa1xmfeiu10e, insights-management fa1dmfeiuf1z, international-shipping 6q1986s9mfeiutov, inventory-management g12drqumhasxhm1, item-management fa24mfeivo4z, on-request-report-management 1d93t23mfeivwv4, order-management 2q92q824mlzjal7w, price-management e752omfeiwv5q, promotion-management e752cjmfeix8xh, item-report e5al17mfeixll4, settings-management 8wg4scgmfeixtu3, fulfillment-management 8wg4sc2umfeiykfu. The CA project has its changelog module disabled ("changelog":false in project config).

**Decommission date: none found, and the sources conflict.**
- FAQ [S15]: "The legacy country-specific APIs for Canada, Mexico, and Chile will be decommissioned." And: "Existing integrations will continue to function until a decommission date is announced." The second sentence appears twice, once generically and once under Canada.
- Global What's New, "Token-based authentication for Global APIs including Canada", dated "Jan 2026" [S17]: "Removed: Digital certification authorization method is no longer supported ... New: Token-based authentication for Canada is required ... Existing integrations using the deprecated digital certification method must migrate to the new token system to maintain access."
- Whether signature auth on `/v3/ca/...` currently returns errors is UNVERIFIED. The "no longer supported" wording reads as a policy statement, not a dated cutoff, and the FAQ, updated about 4 months ago, still says legacy works until a date is announced.

**Mapping spreadsheet** [S18], `Global partner API - Market capability mapping-2026-07-06.xlsx`: every legacy `/v3/ca/X` row maps to `/v3/X`. The only CA row marked "No" is `POST /v3/ca/growth/assortment/recommendations/download`, listed as "API is Decommisioned."

## 3. Specific endpoints

| SDK op | US status | CA legacy → Global |
|---|---|---|
| `POST /v3/feeds?feedType=inventory` (updateBulkInventory) | Active. Spec 1.4, JSON or XML. `MP_INVENTORY` (spec 1.5, multi-node, JSON only) also exists. No deprecation notice found [S13][S20] | `POST /v3/ca/feeds` "Bulk update" → `/v3/feeds`. The Global op accepts `feedType` `inventory` or `MP_INVENTORY` [S18][S19] |
| `GET /v3/items/{id}` | Active (getAnItem). Additive changes 2026-06/07 only [S2] | `GET /v3/ca/items/{sku}` → `/v3/items/{sku}`. The sheet mislabels this row "Retire an item". The Global ref page `getanitem` is `/v3/items/{id}` [S18] |
| `GET /v3/inventory` | Active | `/v3/ca/inventory` → `/v3/inventory` (JSON only in Global) |
| `GET /v3/inventories/{sku}` | Active | Sheet maps only `/v3/ca/inventories` (no `{sku}`) → `/v3/inventories`. A per-SKU CA mapping is UNVERIFIED |
| `GET /v3/feeds/{feedId}` | Active | `/v3/ca/feeds/{feedId}` → `/v3/feeds/{feedId}` |
| `POST /v3/feeds?feedType=MP_ITEM` (itemBulkUploads) | Active. Requires 5.x spec since 2025-08-31. Legacy `item` feedType removed 2025-09-17 | `/v3/ca/feeds` → `/v3/feeds`. **In Global, `MP_ITEM` is "US Only". CA uses `MP_ITEM_INTL`** [S19] |
| `GET /v3/settings/shipping/shipnodes` (getAllFulfillmentCenters) | Active | `/v3/ca/settings/shipping/shipnodes` → `/v3/settings/shipping/shipnodes` |

None of these US operations is flagged `deprecated` in the current US specs or listed in the deprecation guide [S1][S20].

## 4. Rules API (US) and Events API (CA)
- **US Rules API**: no deprecation notice found in the US changelog (2025-01 onward), What's New, the deprecation guide, or the mapping spreadsheet. Probe URLs return 404. Why it was removed and when: UNVERIFIED. It may have been removed before the changelog began in 2025-01.
- **CA Events API**: not present in the legacy CA registries or the CA mapping sheet. No notice found. UNVERIFIED. The closest Global replacement is the Notifications/webhooks API. Per the Global What's New, "Buy Box webhook notifications are now available in Canada, Mexico, and Chile" (2026-10-27) [S6g]. That this replaces the Events API is my inference, not a documented statement.

## Sources
- S1 https://developer.walmart.com/us-marketplace/docs/walmart-marketplace-api-deprecation-guide
- S2 https://developer.walmart.com/us-marketplace/changelog (pages 1–6, and each post at /us-marketplace/changelog/<slug>, e.g. /changelog/september-3-2026-release, /changelog/september-17-2025-release, /changelog/march-19-2026, /changelog/november-5-2026-release, /changelog/oct-22-2025-release)
- S3 https://developer.walmart.com/global-marketplace/docs/walmart-marketplace-api-deprecation-guide
- S4 https://developer.walmart.com/us-marketplace/docs/price-management-api-overview-deprecated
- S5 https://developer.walmart.com/us-marketplace/docs/get-wfs-inventory-legacy
- S6 https://developer.walmart.com/us-marketplace/page/whats-new ; S6g https://developer.walmart.com/global-marketplace/page/whats-new
- S7 https://developer.walmart.com/us-marketplace/page/deprecation-notice-items-spec-4x-versions
- S8 https://developer.walmart.com/us-marketplace/docs/item-spec-versioning-and-diff-reporting
- S9 https://developer.walmart.com/us-marketplace/page/security-update-tls-version-upgrade
- S10 https://developer.walmart.com/us-marketplace/page/deprecation-notice-price-incentives-program-api-updates
- S11 https://developer.walmart.com/us-marketplace/page/deprecation-simplified-shipping-settings-apis
- S12 https://developer.walmart.com/us-marketplace/page/update-automotive-product-types-and-attributes
- S13 https://developer.walmart.com/us-marketplace/docs/bulk-inventory
- S14 https://developer.walmart.com/ca-marketplace/docs/global-marketplace-apis
- S15 https://developer.walmart.com/ca-marketplace/docs/global-api-migration-faq
- S16 https://developer.walmart.com/global-marketplace/reference/getinventory (also getanitem, getallfulfillmentcenters, getfeeditemstatus)
- S17 https://developer.walmart.com/global-marketplace/page/token-based-authentication-for-ca-marketplace-apis
- S18 https://developer.walmart.com/ca-marketplace/docs/market-specific-to-global-api-mapping → https://developer.walmart.com/file/mp/global/Global%20partner%20API%20-%20Market%20capability%20mapping-2026-07-06.xlsx
- S19 https://developer.walmart.com/global-marketplace/reference/itembulkuploads , https://developer.walmart.com/global-marketplace/reference/updatebulkinventory
- S20 US registries via https://dash.readme.com/api/v1/api-registry/<uuid> (inventory 22eckdhmr9igu74, feed 1ll8566gmsf4pry5, item 206d9amt1yl57f, settings 1hmzcklmshvsx6g, plus the rest of the US list)
