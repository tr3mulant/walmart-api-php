# Upstream and schema drift since 0.7.0, and whether the CA XML patch survives a regenerate

Research for [#7](https://github.com/tr3mulant/walmart-api-php/issues/7) (map [#4](https://github.com/tr3mulant/walmart-api-php/issues/4)).
Run on 2026-12-11 against `canada-xml-compatibility` @ `594cebcf`.

## Answer

- **(a) Upstream:** nothing past v0.7.0 worth taking. highsidelabs `main` == `v0.7.0`, last push 2024-08-08, and no
  branch, PR or fork has OAuth work. One fork has a template fix worth copying for PHP 8.4 (explicit nullable params).
- **(b) Schemas:** `utils/download-schemas.php` is dead: every request returns 404. Walmart moved its docs to a ReadMe
  hub. The specs are still public through ReadMe's API registry. Against them, every US/CA/MX Marketplace API has
  grown (108 operations added, 11 removed). The Supplier (DSV) and Content Provider specs are no longer on the hub.
  The token endpoint already accepts `authorization_code`/`refresh_token`, both in the committed schema and live, so
  OAuth needs runtime work, not a schema refresh.
- **(c) Regenerate:** with the **committed** schemas, the pipeline reproduces `src/` byte for byte, apart from
  whitespace in 6 supporting files. It also reverts `composer.json` to `symfony/uid ^6.1`. With **fresh** schemas,
  the CA XML customization does **not** reproduce. `customize-schemas.php` crashes on CA Inventory. 5 of 36 APIs fail
  the generator's spec validation, including US Orders and CA Inventory. The regenerated CA `ItemResponses` is a
  PHP fatal. `customize-schemas.php` is non-idempotent in three ways, not one.

## (a) highsidelabs/walmart-api-php and forks

Source: `gh api repos/highsidelabs/walmart-api-php`, `.../branches`, `.../tags`, `.../compare/v0.7.0...main`,
`gh pr list`, `gh issue list`, `gh api .../forks`, and `compare/main...<fork>:<branch>` for every fork pushed after 2024-08-08.

- Upstream: branches `main`, `php-7.4`. The last tag is `v0.7.0`, and `main` is 0 ahead of it. Last push 2024-08-08.
  18 open issues.
- Open PRs: #21 (dpash, `openapi-generator` via npm, already in this fork as `23c0f6a4`), #20 (sandbox host via
  `setHost`), #12 (orderLines type). Closed: #26 (drop `symfony/uid`), #32 (2026-01, CA order/item to array, no body).
- Relevant issues: #22 `customize-schemas.php is not idempotent` (open). The maintainer said he would rebuild the
  pipeline like `jlevers/selling-partner-api` v6 and later Saloon, and never did. dpash reported in 2024 that
  "Walmart have considerably updated their JSON schema … it no longer builds". #5/#14 (CA responses broken) are still open.
- Forks with commits past upstream (26 forks; none mention OAuth in commit messages. GitHub code search does not index
  these forks, so a code-level search was not possible):

| Fork | Ahead | What | Worth taking? |
| --- | --- | --- | --- |
| Bucked-Up | 4 (2026-11) | `?Type $x = null` in `BaseApi.hbs`/`model_generic.hbs`; void `WithHttpInfo` fix in `api.hbs` | **Yes**, template-level, needed for PHP 8.4 deprecations |
| caromatias | 31 | Hand edits to `src/` Orders models, version 0.8–0.10 | No (hand edits to generated code) |
| jlhernandez1388 | 9 | Bulk uploads as JSON instead of multipart, `sanitizeTimestamp` fix (src edits) | Maybe the idea, not the code |
| quocvu88 (`-sdk`) | 12 | Insights performance endpoints, CA order/item parsed to arrays | No (fresh schemas carry the Insights endpoints) |
| OctavaWMS | 6 | Shipping API schema + `symfony/uid` removal | No |
| jmagaro88 | 13 | Order line status enum relaxations (src edits) | No |
| dpash `fix-getallorders` | 6 | orderLines type via replacements, `symfony/uid` 7 | Already covered here |
| emjay64, roja45, razvanaldo, su-pavel | 1–5 | composer constraint bumps, a settlement report type | No |

## (b) Published schemas vs `resources/`

`composer download-schemas` (POST `https://developer.walmart.com/api/detail`) returned **HTTP 404 for every API**,
re-checked by hand with curl. developer.walmart.com is now a ReadMe hub (`us-marketplace`, `ca-marketplace`,
`mx-marketplace` projects). Each reference page carries `"oasPublicUrl":"@walmart-1/v1.0#<uuid>"`, and
`https://dash.readme.com/api/v1/api-registry/<uuid>` returns that API's full OpenAPI 3.0.1 spec, with
`components.schemas`, the same shape as before. I fetched one spec per sidebar category (US 28, CA 13, MX 15 APIs).
The specs cover every operation in the sidebars (US 235 ops vs 232 listed, CA 79 vs 77, MX 77 vs 77).

There is no hub project for Supplier (DSV) or Content Provider APIs, so `us/supplier/*` and `us/cp/feeds` have no
current published source that I could find. These committed APIs have no live counterpart: `ca/mp/events`,
`us/mp/reports` (retired 2022), `us/mp/rules`. These live US APIs are new, with no code here: Advertising, Claims,
Disputes, Payments, Payment Reports, Recommendations, Rich Media, Ship With Walmart, Simplified Shipping Settings,
Simulations, Walmart+. CA gains Assortment Recommendations, Fulfillment, Insights and On-request Reports.

Diff of committed vs raw live, by operation (method+path), parameters (ignoring the auth headers that customize strips)
and component property names:

| API | Ops +/- | Notable breaking changes |
| --- | --- | --- |
| **US Feeds** | 0/0 | `FeedRecordResponse`/`PartnerFeedResponse`: `error` → `errors` |
| **US Inventory** | +1/0 (`GET /v3/wfs/inventory`) | `POST /v3/feeds` lost its `operationId` (`updateBulkInventory`); `WM_SANDBOX` header added to most ops; `GET /v3/fulfillment/inventory` deprecated |
| **US Items** | +3/-1 | `DELETE /v3/items/{SKU}` → `{sku}`; `GatewayError`, `TaxonomyResponseDTO` removed; `productIdType` no longer required; many new query params |
| **CA Feeds** | 0/0 | `error` → `errors` (with `xml.name: error`) on 3 components |
| **CA Inventory** | +3/0 (MWH `/v3/ca/inventories`, `/v3/ca/lagtime`) | components 3 → 21; `LagTimeDTOMWH.payload` is malformed (`type: array` with `properties`, no `items`) |
| **CA Items** | +2/0 | `ItemResponses.itemResponse`/`errors`; `GET /v3/ca/items` and `/v3/ca/items/{sku}` now offer `application/json` as well as XML |
| US Orders | 0/0 | the 5 `nextCursor` params (`hasMoreElements`, `soIndex`, `poIndex`, `partnerId`, `sellerId`) are gone: they existed only through `additions.json`, emptied by `16b86b77`; `PhoneValidity` fields renamed; `WM_SANDBOX` added |
| CA Orders | +2/-1 | `getAllWFSOrders` removed; `createdStartDate` now required on released orders |
| US Fulfillment / Insights / Price | +19/-1, +25/-2, +7/-2 | large additions; Price adds paths with query strings (`/v3/feeds?feedType=…`) and ops with no `operationId` |
| CA/MX Price, Settings | +5, +8 each | repricer strategies, shipping templates and ship nodes |
| US Auth, MX Auth | 0/0 | `/v3/token` grant types unchanged; live adds a `WM_PARTNER.ID` header on the token request |

## (c) download → customize → generate

Toolchain: `php:8.2-cli` + OpenJDK 21 + Node 20 in Docker, `composer install` (no lockfile is committed, so
php-cs-fixer resolved to 3.95), `npm ci` → openapi-generator 6.6.0 (from `openapitools.json`). OpenJDK 21 needs
`JAVA_OPTS='--add-opens java.base/java.util=ALL-UNNAMED --add-opens java.base/java.lang=ALL-UNNAMED'` or the handlebars
engine throws `InaccessibleObjectException`. All runs were on scratch copies. No regenerated sources are committed.

### Committed schemas → generate (toolchain reproducibility)

`php utils/generate-apis.php` (all 47 APIs, about 7 min) reproduces every file in `src/Apis` and `src/Models` and `docs/`
**exactly**. Drift:

- `composer.json`: `symfony/uid` `^7.1` → `^6.1`, plus the autoload block reformatted. `594cebcf` bumped `composer.json`
  by hand but not `resources/templates/composer.hbs`, so any `composer generate` silently undoes the bump.
- 6 supporting files (`ApiException`, `Configuration`, `HeaderSelector`, `BaseModel`, `ModelInterface`,
  `ObjectSerializer`): a blank line after `<?php` and `foreach(`/`if(` spacing. This comes from the newer php-cs-fixer
  and is cosmetic.

So the committed `src/` is a faithful function of the committed schemas and templates. No hand edits are hiding in `src/`.

### Idempotency of `customize-schemas.php` (claim from `16b86b77`)

- **On the committed schemas:** a re-run produces **zero diff**. With `additions.json` = `{}`, the committed state is a fixed point.
- **With the pre-`16b86b77` `additions.json`:** confirmed non-idempotent. `GET /v3/orders` params go 21 → 26 → 31,
  with each `nextCursor` param duplicated once more per run (`array_merge_recursive` in `fixSchema`).
- **On fresh schemas:** non-idempotent in two more ways, so a single `composer make` gives a different result from the
  state that was committed:
  1. `x-expose-headers`: pass 1 sets it on the inline response schema, then replaces that schema with a `$ref` and drops
     the flag. Pass 2 sets it on the `$ref`. This affects 32 of 36 refreshed files. Upstream #22 already reported it.
  2. CA XML rename bug: `replaceComponentInlineSchemas()` renames a property to its `xml.name`, then writes the
     component `$ref` back under the **old** name (`$component['properties'][$propertyName]…`). That leaves an
     untyped stub (`"errors": {"items": {"$ref": …GatewayError}}`) next to the renamed property, which keeps its inline
     schema. Pass 2 converts the renamed property's inline schema to a `$ref`, so the output changes again. This hits
     CA Feeds (3 components), CA Items (`ItemResponses`, `ItemRetireResponseV2`) and CA Price.
     The committed schemas never triggered it, because their raw property names already matched `xml.name`.

### Fresh schemas → customize → generate (the real `composer make` path)

1. **customize crashes** on CA Inventory: `TypeError: array_keys(): Argument #1 must be of type array, null given`
   at `customize-schemas.php:351`, caused by the malformed `LagTimeDTOMWH.payload`. Because the script processes
   schemas in `apis.json` order, every schema after CA Inventory is left uncustomized. To get further, I patched only
   the scratch copy (`$property['items']['properties'] ?? []`). It also warns on `$ref`'d parameters (no `in` key)
   and on ops without `operationId`.
2. **generate fails spec validation** for 5 of 36 refreshed APIs, and `generate-apis.php` exits on the first failure:
   US Fulfillment, US On-request Reports, US Orders, US Reviews (`components.securitySchemes is not of type object`,
   and array schemas with no `items`), and CA Inventory (`LagTimeDTOMWH.items is missing`). The remaining 31 were
   generated one at a time.
3. **CA XML customization does not reproduce:**
   - `src/Models/MP/CA/Items/ItemResponses.php` **fails `php -l`**: `Cannot redeclare …ItemResponses::getItemResponse()`.
     The renamed `ItemResponse` and the leftover stub `itemResponse` both camelize to `itemResponse`. This is the only
     lint failure among 406 changed or new files.
   - CA Feeds/Items `error` is now an inline `…ErrorInner[]` instead of `GatewayError[]`, with an extra typeless
     `errors` property.
   - `ItemsApi::getAnItem()` (CA) now returns `ItemResponse` instead of `ItemResponses` and sends `Accept: application/json`.
     The live spec offers JSON, `chooseContentType()` prefers JSON, and the `replacements.json` CA patch only targets
     the `application/xml` content, so it no longer applies. `getAllItems()` also switches to JSON. Whether Walmart CA
     really answers these with JSON is **unverified** (no CA credentials used).
   - The XML handling in `BaseApi.hbs`/`api.hbs`/`ObjectSerializer.hbs` survives, because templates are inputs.
     CA FeedsApi is byte-identical.
4. **Other drift in `src/`** (160 files modified, 246 new; removed APIs are not deleted, because the generator never
   prunes):
   - US Inventory: `updateBulkInventory()` becomes `v3FeedsPost()` (missing `operationId`). The `Inventory` model
     becomes `InventoryRequest`, which changes the signatures of `getInventory`/`updateInventoryForAnItem`.
   - `?string $wMSANDBOX` is appended to 208 US method signatures, because `WM_SANDBOX` is not in the strip list.
   - US Items: `retireAnItem($sKU)` → `$sku`; `getSearchResult()` returns the inline name `GetSearchResult200Response`;
     `getSpec()` returns `Schema207`; `getTaxonomyResponse()` returns `TaxonomyHierarchyResponseForMP`. The
     component-matching heuristic misses more often on the new specs.
   - US Feeds models: `error` → `errors` (getter rename).
   - US Orders could not be regenerated (validation failure). If forced, it would drop the `nextCursor` params unless
     `additions.json` is restored, and restoring it reintroduces the duplication.

## Implications for #4

- A schema refresh cannot be a re-run. It needs: a new downloader (ReadMe registry), customize fixes (input/output
  separation or a guard per issue, the rename/ref bug, `WM_SANDBOX`, `$ref` params, missing `operationId`), and
  per-schema fixes for the 5 validation failures. It also breaks the public API for US Inventory, Items and Feeds,
  and for CA Items.
- Freezing at the committed schemas is cheap and reproducible today. The only fix needed is to make `composer.hbs`
  carry `symfony/uid ^7.1`.
- OAuth 2.0 (authorization code + refresh token) is already in the token schema, so it is template and runtime work
  (`Configuration`/`AccessToken`), not schema work.
- Take the Bucked-Up explicit-nullable template change for PHP 8.4.
