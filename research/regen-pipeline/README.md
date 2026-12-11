# Regeneration pipeline from Walmart's current specs, and CA via Global APIs

Evidence for [Trunk and regeneration strategy](https://github.com/tr3mulant/walmart-api-php/issues/10) (map #4). Run 2026-12-11. Throwaway branch, never merged.

Files:
- `walmart-deprecations.md`: dated Walmart deprecations (US, CA, Global), with quotes and URLs.
- `prep.php`, `gen-b.sh`, `enum-test.php`: pipeline C script, generator wrapper, enum test.
- `global-vs-us.py`: compares Global reference-page OAS with US registry specs.
- `SHA256SUMS`: the fetched registry specs (uuids below).

## Specs fetched

`https://dash.readme.com/api/v1/api-registry/<uuid>`, all 200, OpenAPI 3.0.1.
- US: auth a9esg267mowj5di6, items 206d9amt1yl57f, inventory 22eckdhmr9igu74, feeds 1ll8566gmsf4pry5, settings 1hmzcklmshvsx6g, orders 1n18gg21mvzs3l7k
- Legacy CA: items fa24mfeivo4z, inventory g12drqumhasxhm1, feeds fa1xmfeiu10e, orders 2q92q824mlzjal7w
- Global (`/global-marketplace`) uuids: all 19 tested return `REGISTRY_NOTFOUND`. Each `/global-marketplace/reference/<slug>` page embeds a one-op OAS in its `ssr-props` script.

## Pipelines (10 APIs: US auth/items/inventory/feeds/settings/orders, CA items/inventory/feeds/orders)

| | A: customize + 6.6.0 + repo templates | B: raw + 7.28 stock | C: `prep.php` + 7.28 `php-nextgen` |
|---|---|---|---|
| Pre-processing | customize fatals on CA Inventory (L351), 42× `Undefined array key "in"`, not idempotent | none | 83 lines, idempotent |
| Validation errors | us/orders 3, ca/inventory 1 | us/auth 3, ca/inventory 1 | 0 |
| `php -l` on 8.4.28 | 1 fatal (`ItemResponses::getItemResponse()` redeclared), 236 implicit-nullable | 3 fatals (`$contentType` redefined), +1 parse error on nextgen | 0 (707 files) |
| Header params in signatures | US Orders only | every op | none |
| Time | 2 m 57 s | ~33 s | 17–22 s |

C options: `--openapi-normalizer KEEP_ONLY_FIRST_TAG_IN_OPERATION=true --additional-properties enumUnknownDefaultCase=true`, invoker package `Walmart\<CC>\<Api>`, `variableNamingConvention=camelCase`. Docker `openapitools/openapi-generator-cli:v7.28.0` (latest, 2026-11-26).

`prep.php` steps:
1. Resolve `$ref` params, then drop SDK-managed headers: `WM_SEC.ACCESS_TOKEN`, `WM_SEC.AUTH_SIGNATURE`, `WM_SEC.TIMESTAMP`, `WM_CONSUMER.ID`, `WM_QOS.CORRELATION_ID`, `WM_SVC.NAME`, `WM_CONSUMER.CHANNEL.TYPE`, `WM_SANDBOX`, `Authorization`, `Content-Type`. It keeps `WM_PARTNER.ID` and `WM_MARKET`.
2. One `accessToken` apiKey security scheme, plus basic auth on `/v3/token`. The raw specs disagree: some reference an undefined `basicScheme`, Items declares none.
3. Generic spec-bug fixes: drop a non-object `default` on an object schema (US Auth Scopes), and synthesize `items` for an array with no `items` (CA LagTimeDTOMWH).
4. Name US `POST /v3/feeds` (Inventory tag, no operationId) `updateBulkInventory`.
5. Replace inline schemas that deep-equal a component with a `$ref`. Models drop from 864 to 637.
6. Keep `{}` as `{}` (PHP decode otherwise yields `[]`).

C signatures for consumer methods:
- `updateBulkInventory(string $feedType, \SplFileObject $file): FeedId|FeedErrors`. The fresh US spec has no `shipNode`; Global does.
- `getInventory(string $sku, ?string $shipNode=null): GetInventory200Response`
- `getMultiNodeInventoryForSkuAndAllShipnodes(...): InventoriesDTO`
- `getAllFulfillmentCenters(?bool ...): GetAllFulfillmentCenters200ResponseInner[]`
- `tokenAPI(string $grantType, ?string $wMPARTNERID=null, ?code, ?redirectUri, ?refreshToken): TokenAPI200Response`
- `getAnItem` / `itemBulkUploads` / `getFeedItemStatus` return `<Op>200Response` unions.

C leftovers:
- Names longer than 64 characters (US Orders 39, Settings 42).
- JSON/XML duplicate models (`…Response1…`).
- The support classes duplicated in each per-API namespace.
- The dropped headers need a Guzzle middleware (UNVERIFIED).

## Unknown enum values

- The fresh US Orders spec has 0 `PickupReady`; its enum is Created, Acknowledged, Shipped, Delivered, Cancelled, Refund.
- Deserializing status `SomethingNew` throws `InvalidArgumentException` in A, B and C by default.
- With `enumUnknownDefaultCase=true` the status deserializes as `unknown_default_open_api`, and the raw value is lost.
- A's templates throw at `model_generic.hbs:244` and `ObjectSerializer.hbs:89,494`; there is no hook.

Side finding: `orderDate` is `format: date-time` but described as Unix epoch. `1700000000000` throws `DateMalformedStringException` in every pipeline. The live format is UNVERIFIED.

## Global vs US (`global-vs-us.py`, the 6 usurper ops)

Every op has the same path and operationId. Global adds required `WM_MARKET` (us/ca/mx/cl) and `WM_GLOBAL_VERSION` (3.1), and is JSON only.
- getInventory, getFeedItemStatus: JSON 200 schema identical.
- getAnItem: US has an extra `responseRecord.isCustomerFavorite` and query `includeCustomerFavoritesStatus`.
- getAllFulfillmentCenters: Global has an extra `postalAddress.telephoneNo`.
- itemBulkUploads: Global `feedType` adds `MP_ITEM_INTL` and drops `DELETE_ITEM`; US request has an extra `payload` part.
- updateBulkInventory: Global keeps its operationId and `shipNode`; the US spec lost both.

The Global and US `apiRegistries` file lists mirror each other (30 each, near-identical names). Walmart's FAQ says Global is "backward compatible with the current US APIs".

## Legacy CA Items content types (now moot: CA goes via Global)

`getAllItems` and `getAnItem` declare JSON and XML in the fresh legacy spec. The committed SDK sends `Accept: application/xml`; B and C send `application/json,application/xml;q=0.9`.
