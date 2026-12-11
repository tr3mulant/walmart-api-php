# PROTOTYPE: generated package layout (throwaway, never merged)

Evidence for [Generated package layout](https://github.com/tr3mulant/walmart-api-php/issues/16) (map #4). Run 2026-12-11.

The inputs are the 6 US registry specs from [research/regen-pipeline](https://github.com/tr3mulant/walmart-api-php/tree/research/regen-pipeline/research/regen-pipeline) (SHA256SUMS match), its `prep.php`, and openapi-generator 7.28 `php-nextgen` with stock templates, `KEEP_ONLY_FIRST_TAG_IN_OPERATION=true` and `enumUnknownDefaultCase=true`.

## Files

- `gen.sh A|B <out>`: generates the 6 APIs (auth, items, inventory, feeds, settings, orders) in layout A or B.
- `prep2.php` / `prep2.diff`: `prep.php` plus one rule. It drops `application/xml` from request and response content when `application/json` is also declared.
- `shared-serializer-demo.php`: the layout B failure.
- `lib/`, `autoload.php`, `usurper-demo.php`: a hand-written entry-point sketch over layout A. Guzzle `MockHandler` + history.

## Candidate layouts

| | A: per-API invoker | B: shared invoker | C: one merged spec |
|---|---|---|---|
| Namespaces | `Walmart\Items\Api\ItemsApi`, `Walmart\Items\Model\*`, `Walmart\Items\Configuration` | `Walmart\Api\ItemsApi`, `Walmart\Model\Items\*`, one `Walmart\Configuration` | `Walmart\Api\*`, `Walmart\Model\*` |
| Support classes | one copy per API (6 here, about 30 for all of Marketplace) | one copy | one copy |
| Works with stock templates | yes. Lint is clean on 8.5, and deserialize/serialize round-trips | **no**. `ObjectSerializer` and `FormDataProcessor` are bound to one model package (`use Walmart\Model\Items\ModelInterface`, `'\Walmart\Model\Items\OneOfInterface'`, discriminator prefix). A Feeds model serializes to `{}`, which silently sends an empty body | **no**. `POST /v3/feeds` is both `itemBulkUploads` (items) and `updateBulkInventory` (inventory), and one OAS document can't hold both. It also has 5 component-name clashes with different shapes (`Cause`, `ShippingTemplate`, `FeedId`, `Payload`, `GatewayError`) |

Apart from the namespace, the support classes in A differ only in their docblock header and in the host `description` strings in `Configuration`.

## Model naming (layout A)

| API | models | name >64 chars | `…1` dupes | after the JSON-only rule: models / >64 / dupes / longest |
|---|---|---|---|---|
| Auth | 12 | 0 | 0 | 12 / 0 / 0 / 31 |
| Items | 136 | 5 | 7 | 128 / 5 / 0 / 83 |
| Inventory | 46 | 5 | 0 | 46 / 5 / 0 / 83 |
| Feeds | 30 | 1 | 8 | 24 / 1 / 0 / 78 |
| Settings | 142 | 40 | 2 | 142 / 40 / 2 (`CarrierDetail1`, `ThirdPartyShipNode1`) / 134 |
| Orders | 154 | 36 | 32 | 128 / 27 / 0 / 146 |

Every one of the 27 XML responses also declares JSON. The JSON-only rule changes no signature of usurper's 7 ops or of `tokenAPI`. The long names are nested inline schemas, e.g. `GetAllOrders200ResponseListElementsOrderInnerOrderLinesOrderLineInner…`. PHP has no class-name limit. Fixing them would take a prep rule that names inline schemas, which comes with collision handling.

## Entry point (sketch, `lib/`)

The hand-written `Walmart\Walmart::marketplace($config)->items()` returns the generated `Walmart\Items\Api\ItemsApi`. The Guzzle client comes from a middleware that sets the token, `WM_MARKET` and the correlation ID, so the generated code never sees auth. Each generated `Configuration` only carries the host. `usurper-demo.php` output:

```
Walmart\Inventory\Model\GetInventory200Response amount=3
Walmart\Feeds\Model\GetFeedItemStatus200Response status=PROCESSED SUCCESS
GET https://marketplace.walmartapis.com/v3/inventory?sku=S1 market=ca token=TOKEN
GET https://marketplace.walmartapis.com/v3/feeds/F1?includeDetails=false&offset=0&limit=50 market=ca token=TOKEN
```

## usurper's imports, today vs layout A

| today | layout A |
|---|---|
| `Walmart\Apis\MP\US\FeedsApi`, `…\CA\FeedsApi` | `Walmart\Feeds\Api\FeedsApi` (one class, market from config) |
| `Walmart\Apis\MP\US\InventoryApi`, `…\CA\InventoryApi` | `Walmart\Inventory\Api\InventoryApi` |
| `Walmart\Models\MP\US\Feeds\PartnerFeedResponse` | `Walmart\Feeds\Model\PartnerFeedResponse` (exists; `getFeedItemStatus` now returns `GetFeedItemStatus200Response`) |
| `Walmart\Models\MP\US\Feeds\PartnerItemIngestionStatus` | `Walmart\Feeds\Model\PartnerItemIngestionStatus` |
| `Walmart\Models\MP\{US,CA}\Inventory\FeedId` | `Walmart\Inventory\Model\FeedId` |
| `Walmart\ApiException`, `Walmart\ObjectSerializer` | `Walmart\<Api>\ApiException`, `Walmart\<Api>\ObjectSerializer` (per API) |
| `Walmart\Models\BaseModel` | `Walmart\<Api>\Model\ModelInterface` (per API) |
