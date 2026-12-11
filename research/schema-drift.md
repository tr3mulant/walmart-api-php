# Schema drift since v0.7.0: upstream, Walmart's published specs, regenerate fidelity

Answers [#7](https://github.com/tr3mulant/walmart-api-php/issues/7) (map: #4). Tree: `canada-xml-compatibility` @ `594cebcf`.
Run 2026-12-11 with Docker image `walmart-gen:research` (PHP 8.2.30, OpenJDK 21, node, composer) and
openapi-generator 6.6.0 via `@openapitools/openapi-generator-cli`. Builds on #5 (`research/walmart-oauth2`)
and #6 (`research/php84-85-compat`); doesn't repeat them.

## Answer in brief

- **(a) Upstream is dead, and there's no OAuth work anywhere.** highsidelabs `main` = `v0.7.0` (2023-08-18). All 26 forks checked:
  none implements the authorization-code or refresh-token flow. Worth taking: the `orderLines` type fix (but fix it at the root,
  see (c)), `getAnOrder` unwrapping `->order` (unverified), accepting unknown `OrderLineStatusType` values, and the
  PHP 8.4 template fixes in Bucked-Up (duplicate #6's plan).
- **(b) The `api/detail` download endpoint is gone** (POST → 404, GET → 302 to `/`). The portal is now ReadMe, and every
  Marketplace API's OpenAPI 3.0.1 JSON is publicly fetchable from ReadMe's API registry
  (`https://dash.readme.com/api/v1/api-registry/<uuid>`, no auth). That's the source to use. The drift is large: 10 new US APIs,
  4 new CA APIs, US Rules and CA Events are gone, and the four core APIs gained ops and changed shapes. Details below.
- **(c) Regenerating from the committed schemas reproduces `src/`** (only `composer.json` and php-cs-fixer whitespace in
  6 supporting files differ). **A refresh from fresh specs does not work as-is.** `customize-schemas.php` fatals on the new CA Inventory
  spec, is still non-idempotent (stable after 2 passes), and doesn't resolve `$ref` parameters, so auth headers leak into every
  US Orders/Items/Inventory method signature. Two specs fail generator validation, and the CA XML patch partly regresses.

## (a) Upstream and forks

Source: `gh api` on `highsidelabs/walmart-api-php` (branches, PRs, issues, forks, `compare/main...<fork>:<branch>`).

- Upstream: branches `main` (`575b6116`, v0.7.0) and `php-7.4`. Last push 2024-08-08. No commits after 0.7.0.
  Open PRs: #21 (dpash node generator, already merged in this fork), #20 (sandbox host via `setHost`), #12 (orderLines type).
  Closed unmerged: #26 (drop unused `symfony/uid`, same conclusion as #6), #16 and #32 (getAnOrder/orderLines and CA XML hacks).
- Open upstream issues mirror our pain: #13/#17/#19 (US `orderLines` wrong type), #22 (customize not idempotent),
  #24/#14/#5 (CA XML), #25/#28 (DateTime query params not stringified), #27 (symfony/uid).

Forks with commits past upstream `main` (excluding ours):

| Fork / branch | Ahead | What | Take? |
|---|---|---|---|
| jmagaro88 `main` | 13 | getAnOrder `->order` unwrap, sanitizeTimestamp ms fix, `OrderLinesType`, **2026-08: `OrderLineStatusType` adds `PickupReady` and stops throwing on unknown statuses** | Yes for the status change (as a template/customize rule, not a hand edit). The rest is covered below |
| jacksivill, camspanos, rcmwizbit, dpash `fix-getallorders`, jlhernandez1388, Bucked-Up (2024), cnx7, quocvu88 | 1–13 | Same family: `orderLines` → `OrderLinesType`, getAnOrder unwrap, timestamp fix, sandbox host | Root-cause it in `customize-schemas.php` instead (see (c)) |
| Bucked-Up `main` | 4 | 2026-11: implicit-nullable fix and void `*WithHttpInfo` return fix | Same as #6's fix list. Do it in our templates |
| jlhernandez1388 `main` | 9 | US bulk feeds (`itemBulkUploads`, `priceBulkUploads`, `updateBulkInventory`) send JSON instead of multipart | Check against the consumer surface; not verified |
| quocvu88 `master` | 12 | Insights performance summary endpoints (hand-written), CA order/item "parse to array" hack | No: a schema refresh brings those Insights ops (see (b)) |
| caromatias `main` | 31 | Adds a Chile (CL) marketplace by hand-uploaded files | No |
| OctavaWMS, emjay64, roja45, su-pavel, razvanaldo | 1–6 | composer/symfony bumps, MX shipping, settlement report type | No |

**OAuth:** zero. No fork touches `authorization_code`, `refresh_token` or `WM_PARTNER.ID` on token calls. #5's design is the only one.

## (b) What Walmart publishes now

### Download endpoint

- `POST https://developer.walmart.com/api/detail` with the `utils/download-schemas.php` body and UA → **404**. GET → **302** to `/`.
  `download-schemas.php` is dead.
- developer.walmart.com is now a ReadMe project (`/us-marketplace/reference/...`, `/ca-marketplace/reference/...`). Each
  reference page embeds `apiRegistries: [{filename, uuid}]` plus per-file `updated_at`. `GET https://dash.readme.com/api/v1/api-registry/<uuid>`
  returns the full OpenAPI **3.0.1 JSON**, publicly, with no key. All 28 US and 13 CA files downloaded with 200.
  `showOpenAPIDownload` is `false` (no UI button), so this is an undocumented but stable ReadMe mechanism, not a Walmart promise.
- **Per-API "OpenAPI client integration guide" pages: only MCS has one.** The US and CA reference page slugs contain exactly one
  `*openapi*` / `*integration-guide*` page (`multichannel-solutions-java-openapi-client-integration-guide`). Its YAML is a
  static zip on the portal (`/file/us/mp/wfs/wfsintegration/multiChannelSolutions.zip`). There are no sibling zips for Items,
  Inventory, Feeds, Orders or Auth.
- **Postman:** official public workspaces exist ("US collection" 21 collections, "CA collection" 13), owned by Walmart's
  Postman account (34477757) and linked from the reference pages. They're fetchable publicly
  (`https://www.postman.com/collections/<owner>-<id>`). But they're **stale**: almost every collection was last updated 2025-02-02
  (US Price 2025-10, US Auth 2026-02). They're Postman v2 collections, not OpenAPI, so getting a spec means a lossy conversion.

**Source ranking for US/CA use (most current and complete first):**
1. **ReadMe API registry JSON**: OpenAPI 3.0.1, every Marketplace API, `updated_at` up to 2026-12-02 (US) and 2026-10-13 (CA). **Use this.**
2. MCS-style static YAML zip: official and current (2026-01-28), but it exists only for MCS, and MCS ops are already in (1).
3. Postman collections: official but frozen at ~2025-02 and not OpenAPI.
4. `api/detail`: dead.

The replacement downloader is small: scrape `apiRegistries` from one reference page per market, map filename → our api code,
and fetch by uuid. One mapping needs care: file names changed (e.g. `item-management.json` ≠ our `items`).

### MCS YAML (`walmart_open_api_spec_multiChannelSolutions.yaml`, OpenAPI 3.0.0, 2026-01-28)

- Servers: `marketplace.walmartapis.com` and `sandbox.walmartapis.com`.
- Security: global `wmAccessToken` (apiKey in header `WM_SEC.ACCESS_TOKEN`). `POST /v3/token` uses `basicAuth`
  (http basic, base64 `clientId:clientSecret`), form body `grant_type` with enum `client_credentials` only. Response: `access_token`,
  `token_type`, `expires_in`. Required headers are `WM_QOS.CORRELATION_ID` and `WM_SVC.NAME`. No signature headers.
- The registry's US Auth spec is more complete. It has the same `/v3/token` with `grant_type` ∈ {`authorization_code`, `refresh_token`,
  `client_credentials`}, `code` and `redirect_uri`, plus a `WM_PARTNER.ID` header. That matches #5.
- **MCS doesn't need an `apis.json` entry.** 11 of its 12 ops are already in the US registry's
  `fulfillment-management.json` / `inventory-management.json` / auth (missing: `GET /v3/fulfillment/orders-fulfillments/details`).
  Refreshing US Fulfillment and Inventory brings MCS. No consumer uses it today, so record only.

### Drift vs `resources/schemas/models` (operations, keyed by method + path)

Old = committed customized schemas (snapshot 2023-08 / 2024-05). New = registry JSON. Script: `ops.py`/`brk.py` (scratch, not committed).

**US**
- New APIs not in `resources/`: advertising (13 ops), claims (6), disputes (2), payment-reports (7), payments (4),
  recommendations (4), richMedia (2), ship-with-walmart (10), simplified-shipping-settings (5), `walmart.json` (1).
- Gone: **Rules** (17 ops, none anywhere in the registry). Reports' 6 ops now live in other files.
- Changed: Fulfillment +19/−1 (inbound booking/quote/BOL/tracking, return orders, channel details), Insights +25/−2
  (performance summary/report family), On-request reports +5 (schedules), Price +7/−2 (repricer incentive → price incentives),
  Settings +3, Assortment recs +2/−3.
- **Feeds**: same 3 ops. Response error array `error` → `errors`; JSON + XML both declared.
- **Inventory**: +`GET /v3/wfs/inventory`. `GET /v3/inventories` `nodes` became an array of `{sku,nodes[]}`. Node
  `status` removed, `inputQty`/`availToSellQty` added. **Bulk `POST /v3/feeds` lost its `operationId`** (the SDK's `updateBulkInventory` disappears).
- **Items**: +`GET /v3/items/gtin-exemption/status`, +`POST /v3/items/spec`. `DELETE /v3/items/{sku}` query param `SKU` → `sku`.
  `GET /v3/items/{id}` response re-rooted (`ItemResponse[]` → `responseRecord`). `NameValueAttribute` → `nameValueAttribute`.
- **Orders**: same 7 ops. `GET /v3/orders` dropped `hasMoreElements`, `soIndex`, `poIndex`, `partnerId`, `sellerId` params;
  `error` → `errors`. Order lines gained `charges`, `fulfillment`, `incentive`, `intentToCancel`, `configId`, etc.
- **Auth**: same 2 ops. The token schema now has all three grant types and `WM_PARTNER.ID` (see MCS above).

**CA**
- New APIs: assortment-recommendations (4), fulfillment (17), insights (2), item-report (1). **Settings**: the committed file is an empty
  stub (`paths` missing); the registry has 8 ops (ship nodes and shipping templates).
- Gone: **Events** (8 ops, not in the CA registry. This is also the API with #6's fatal). CA Reports `GET /v3/getReport` →
  4 `/v3/ca/reports/...` ops. Orders `GET /v3/ca/orders/wfs` removed.
- **Feeds**: same 3 ops; `error` → `errors`.
- **Inventory**: +3 (multi-warehouse: `GET/PUT /v3/ca/inventories`, `PUT /v3/ca/lagtime`).
- **Items**: +`groups/count`, +`/v3/ca/associations`. `GET /v3/ca/items` and `/{sku}` now declare JSON **and** XML
  (the old schemas were XML only).
- **Orders**: +`acknowledgeLines`, +`multiPackageShipping`. `GET /v3/ca/orders/released` makes `createdStartDate` required.
- CA specs declare **no security schemes**, and their header params are still `WM_SEC.AUTH_SIGNATURE`, `WM_SEC.TIMESTAMP`,
  `WM_CONSUMER.ID`. That contradicts #5's finding that CA moved to OAuth. The spec may simply lag the docs; unverified.

Caveat: the old side is post-customization, so content-type and some property-name differences partly reflect
`customize-schemas.php` (it picks one content type and renames CA props to `xml.name`), not Walmart.

## (c) Does download → customize → generate reproduce `src/`?

Setup: `git worktree add <scratch>/wt origin/canada-xml-compatibility`, `composer install`, `npm ci` (generator 6.6.0).
Java 21 needs `JAVA_OPTS="--add-opens java.base/java.util=ALL-UNNAMED --add-opens java.base/java.lang=ALL-UNNAMED"`, or
handlebars fails with `InaccessibleObjectException` on the first model.

**Run 1: generate from committed schemas (no download).** Full `utils/generate-apis.php`, about 8.5 min. Result: 7 files
changed, +14/−12:
- `composer.json`: `symfony/uid ^7.1` → `^6.1` plus psr-4 formatting (the `composer.hbs` drift #6 already found).
- `ApiException`, `Configuration`, `HeaderSelector`, `BaseModel`, `ModelInterface`, `ObjectSerializer`: php-cs-fixer whitespace
  only (the committed copies weren't post-processed).
- Every Api, Model and doc is byte-identical. **The committed `src/` is reproducible from the committed schemas.**

**Run 2: customize the committed schemas again.** A 0-byte diff, so the committed schemas are a fixed point. This also means a
regenerate never needs `customize` unless the inputs change.

**Run 3: fresh specs.** Since download is dead, I put the registry JSON for US+CA Feeds, Inventory, Items and Orders, plus US Auth,
at the paths `download-schemas.php` would write, then ran customize and generate for those APIs only.

1. **`customize-schemas.php` fatals** on CA Inventory: `array_keys(null)` at L351. `LagTimeDTOMWH.payload` is
   `type: array` with `properties` but no `items`, which is a Walmart spec bug the guard at L341–346 admits. A local `?? []` got past it
   (scratch only).
2. 42× `Undefined array key "in"`. New specs put header params behind `$ref: #/components/parameters/...`, and customize
   reads `$param['in']` without resolving the ref. **The auth/correlation headers are no longer stripped**, so
   `getAllOrders(string $wMSECACCESSTOKEN, string $wMSVCNAME, string $wMQOSCORRELATIONID, ...)`, and the same for every US
   Orders, Items and Inventory method (14–16 changed signatures per class). That breaks every caller.
3. **Still non-idempotent on fresh input.** Pass 2 changes paths in all 9 files (it adds `x-expose-headers` to refs that pass 1
   created) plus CA Feeds/Items component schemas. It's stable after pass 2. Today's committed state is the 2-pass fixed point.
4. **Generator spec validation fails** on CA Inventory (`LagTimeDTOMWH.items` missing) and US Orders (`ErrorResponse.items`,
   plus `components.securitySchemes` emitted as `[]` instead of `{}`, a PHP empty-array JSON encoding bug in customize).
   `generate-apis.php` passes no `--skip-validate-spec`, so the run stops. With it added locally:
5. **Drift** (US+CA Feeds/Inventory/Items/Orders + US Auth): `src/` 226 files changed, **+42,010/−1,920**, 127 new files.
   `docs/` 216 files. By class:

   | Area | Files (A/M) | Lines |
   |---|---|---|
   | `Apis/MP/US` (5) | 0/5 | +4596/−967 |
   | `Apis/MP/CA` (3) | 0/3 | +2270/−379 |
   | Models US Items | 47/9 | +13409/−60 |
   | Models US Orders | 32/37 | +9631/−251 |
   | Models CA Inventory | 19/2 | +4084/−4 |
   | Models CA Orders / Items | 11/5, 12/4 | +3111, +2936 |
   | Models US Feeds / Inventory / Auth, CA Feeds | small | <1k each |

   Public methods: removed `US\InventoryApi::updateBulkInventory` (no `operationId` upstream) and `CA\OrdersApi::getAllWFSOrders`.
   Added `getWFSInventoryDetails`, `getGtinExemption`, `getSpec`, `getMWHInventory`, `inventoryLagTimeMWH`,
   `updateMWHInventoryForAnItem`, `getMWHItemAssociations`, `getVariantCount`, `acknowledgeOrderLinesCA`, `multiPackageUpdatesCA`.
   Only 4 committed models became orphans; generate never deletes files.
6. **US `orderLines` is still `RefundLinesType`** in `Order` and `GetOrderResponseRecord`, even though Walmart's spec inlines the
   correct shape (`charges`, `item`, ...). The root cause is `findMatchingComponent()`: it matches inline schemas to components
   by top-level property names only (`['orderLine']`), so it can't tell `OrderLinesType` from `RefundLinesType`. **Every fork's
   hand patch, and upstream #13/#17/#19, trace to this heuristic, not to Walmart.**

### Does the CA XML patch survive?

Partly. The patch has three parts:
- `api.hbs` XML handling (`jsonEncodeXML`, namespace handling): **survives**. It's a template, and regenerated CA Apis still use it.
- customize's CA `xml.name` property rename: **runs**. New CA specs carry more `xml` annotations (Items 54, was 10; Inventory 23, was 0).
- `replacements.json` CA getAnItem → `ItemResponses`: **lost**. The replacement targets the `application/xml` content key, but
  `GET /v3/ca/items/{sku}` now declares JSON first, so `getAnItem` returns `ItemResponse` again. Also, `getAllItems` now sends
  `Accept: application/json` (was `application/xml`), because the new spec lists JSON only for it.
  Whether CA actually serves JSON now is **unverified** (needs live CA credentials). If it doesn't, CA Items breaks after a refresh.

## Sources

- Upstream: `gh api repos/highsidelabs/walmart-api-php/{branches,tags,commits,forks}`, `gh pr list/view/diff -R highsidelabs/walmart-api-php`, `gh issue list -R highsidelabs/walmart-api-php`
- Fork deltas: `gh api repos/highsidelabs/walmart-api-php/compare/main...<owner>:<repo>:<branch>`
- Portal: `https://developer.walmart.com/us-marketplace/reference/tokenapi`, `https://developer.walmart.com/ca-marketplace/reference/rejectassortmentrecommendations` (embedded `apiRegistries`, `updated_at`, `showOpenAPIDownload`)
- MCS guide: `https://developer.walmart.com/us-marketplace/reference/multichannel-solutions-java-openapi-client-integration-guide`
- Specs: `https://dash.readme.com/api/v1/api-registry/<uuid>` (e.g. US Items `206d9amt1yl57f`, CA Items `fa24mfeivo4z`, US Auth `a9esg267mowj5di6`)
- Postman: `https://www.postman.com/_api/workspace/e352a845-5a81-4cbe-9122-9b33bac31bf3` (US), `.../a421c203-4534-46c7-ac4a-8ac70723c2fc` (CA), `https://www.postman.com/_api/collection/<owner>-<id>`
- User-supplied MCS YAML (OpenAPI 3.0.0, 2026-01-28)
- Code: `utils/customize-schemas.php` L317–380 (rename + match), L341–351 (crash), `utils/download-schemas.php`, `utils/generate-apis.php` L55–69, `resources/schemas/modifications/replacements.json`
