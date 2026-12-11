# Consumer surface of walmart-api-php

Answers [#8](https://github.com/tr3mulant/walmart-api-php/issues/8): which parts of the SDK do usurper and
laravel-walmart-api actually use, and what must the next release keep stable?

## Sources (exact revisions read)

| Repo | Revision | Why this one |
| --- | --- | --- |
| tr3mulant/walmart-api-php | `canada-xml-compatibility` @ `594cebcf` | usurper's `composer.lock` pins this commit |
| tr3mulant/laravel-walmart-api | `v1.0.5` @ `8c37e237` | usurper's `composer.lock` pins this tag; `main` differs only in README/composer.json |
| tr3mulant/usurper | `main` @ `811beacb` | `grep -rn 'Walmart\\' app config tests database` |

Paths below are relative to each repo. `SDK:` = walmart-api-php, `LWA:` = laravel-walmart-api, `U:` = usurper.

## Short answer

- usurper calls the SDK almost entirely **through laravel-walmart-api** (`LaravelWalmartApi::provider('marketplace', $credentials)->{items|inventory|feeds|settings}()`), never building `Walmart\Configuration` itself.
- Production code touches **7 API methods** on 5 classes (US + CA Marketplace), ~10 model classes, `ApiException`, `Country`, and two constant sets. Tests add `ObjectSerializer::deserialize` and `BaseModel`.
- laravel-walmart-api is the only consumer of **internals**: it subclasses `Walmart\Walmart` and `Walmart\Configuration`, overrides the protected `Configuration::sign()`, and drives OAuth via `AuthenticationApi::tokenAPI()`.
- No consumer calls the CA XML helpers (`jsonEncodeXML`, `stripNamespacesXML`, `isArrayableType`) directly. usurper depends on their **behavior** (CA responses deserialize into models), not their names.
- Everything else (the other ~40 API classes' signatures, every unlisted model, `BaseApi` protected methods, `HeaderSelector`, XML helper names) can change freely, with one structural constraint: API class FQCNs must keep the `Walmart\Apis\{MP|CP|Supplier}\{US|CA|MX}\*` shape (see §2.3).

## 1. usurper

### 1.1 How it gets an API instance

All production calls go through `U:app/Services/Inventory/Marketplace/Walmart/Api.php`:

- `LaravelWalmartApi::provider('marketplace', $this->getCredentials())->items()` — `Api.php:477`, `:729`
- `...->inventory()` — `Api.php:517`, `:760`, `:801`
- `...->feeds()` — `Api.php:572`
- `...->settings()` — `Api.php:650`

`getCredentials()` returns the package's `Credentials` model (`Api.php:863-866`); usurper subclasses it only to add fillable columns (`U:app/Models/WalmartApi/Credentials.php:9`). usurper never builds `Walmart\Configuration`, `AccessToken`, or a `Walmart\Walmart` provider itself. Auth is entirely the package's job (§2.2).

### 1.2 SDK methods called (production)

| Accessor → class | Method and args usurper passes | usurper line | SDK signature |
| --- | --- | --- | --- |
| `items()` → `MP\US\ItemsApi` | `itemBulkUploads($feedType, SplFileObject)` | `Api.php:486` | `SDK:src/Apis/MP/US/ItemsApi.php:2686` |
| `items()` → `MP\US\ItemsApi` / `MP\CA\ItemsApi` | `getAnItem($sku, $productIdType)` | `Api.php:738` | US `ItemsApi.php:479` (2 args); CA `ItemsApi.php:772` (1 arg; PHP drops the extra) |
| `inventory()` → `MP\US\InventoryApi` / `MP\CA\InventoryApi` | `updateBulkInventory($feedType, SplFileObject, $shipNode)` | `Api.php:527` | US `InventoryApi.php:1411`; CA `InventoryApi.php:379` (no `$shipNode`) |
| `inventory()` → US / CA | `getInventory($sku, $shipNode)` | `Api.php:769` | US `InventoryApi.php:67`; CA `InventoryApi.php:62` (no `$shipNode`) |
| `inventory()` → `MP\US\InventoryApi` | `getMultiNodeInventoryForSkuAndAllShipnodes($sku, $shipNode)` (US-only guard at `Api.php:794`) | `Api.php:810` | `InventoryApi.php:711` |
| `feeds()` → `MP\US\FeedsApi` / `MP\CA\FeedsApi` | `getFeedItemStatus($feedId, 'true'/'false', (string)$offset, (string)$limit)` | `Api.php:589-594` | US `FeedsApi.php:757`; CA `FeedsApi.php:756` |
| `settings()` → `MP\US\SettingsApi` | `getAllFulfillmentCenters(bool)` | `Api.php:659` | `SettingsApi.php:1558` |

Note the US/CA arity differences: usurper relies on PHP silently ignoring surplus positional args when the CA class is returned. Adding a required parameter to the CA signatures, or reordering, breaks usurper.

### 1.3 Models, constants, exceptions (production)

- Return values are consumed as **`BaseModel`**: `(string) $response` (JSON via `__toString`, `SDK:src/Models/BaseModel.php:258`) at `Api.php:534`, `:610`, `:615`, `:667`; `collect($response)` at `:602`, `:666`, `:745`, `:776`, `:817`; `json_decode($response, true)` at `:493`.
- Getters on `US|CA\Feeds\PartnerFeedResponse`: `getFeedStatus()` (`Api.php:349`), `getItemsReceived()` (`:606`), `getItemDetails()` (`:615`) — `SDK:src/Models/MP/{US,CA}/Feeds/PartnerFeedResponse.php:266,334,508`.
- **JSON key shape** read after `(string)` serialization: `feedId`, `feedStatus`, `itemDetails.itemIngestionStatus[].{sku,ingestionStatus}`, `ingestionErrors.ingestionError[].{code,description}` (`Api.php:184`, `:195`, `:345`, `:408`, `:420-423`, `:613-622`, `:986`). Renaming these model properties is a break even though no getter changes.
- Constants: `MP\US\Feeds\PartnerFeedResponse::FEED_STATUS_{RECEIVED,INPROGRESS,PROCESSED,ERROR}` (`Api.php:296-331`); `MP\US\Feeds\PartnerItemIngestionStatus::INGESTION_STATUS_{SUCCESS,INPROGRESS,DATA_ERROR,SYSTEM_ERROR,TIMEOUT_ERROR}` (`Api.php:361-392`). US constants are compared against CA responses too.
- `Walmart\ApiException`: caught at `Api.php:494,535,625,669,709,746,777,818`; `getResponseBody()`, `getResponseHeaders()`, `getCode()`, `getMessage()` at `:922-929`. usurper reads the **raw** error body keys `errors[].message`, `errors[0].code`, `error[].{severity,info}` (`:214-217`, `:245`, `:932-940`) — raw Walmart JSON, not SDK models.
- Type-only imports (docblocks): `MP\{US,CA}\Inventory\FeedId`, `MP\{US,CA}\Feeds\FeedRecordResponse` (`Api.php:27-32`).
- `Walmart\Enums\Country::all()` and `::US` in a **tenant migration** (`U:database/migrations/tenant/2024_04_12_075404_create_walmart_api_credentials_table.php:43-44`). Migrations re-run for every new tenant, so these must never disappear.

### 1.4 Tests

- `ObjectSerializer::deserialize($json, $class, $headers)` returning `\Walmart\Models\BaseModel` — `U:tests/Feature/Services/Inventory/Marketplace/Walmart/ApiMocker.php:56-69`.
- Model FQCNs passed as strings to the serializer: `MP\US\Items\FeedId`, `MP\CA\Items\FeedId`, `MP\US\Inventory\FeedId`, `MP\CA\Inventory\FeedId`, `MP\US\Prices\FeedId`, `MP\US\Inventory\Inventory`, `MP\US\Feeds\PartnerFeedResponse` (`ApiMocker.php:92-97`, `:220`, `:229`; `ApiTestMocks.php:32,50,65,101`).
- `new ApiException($message, $code, $headers, $body)` — `ApiTestConnectionTest.php:106-110` (ctor at `SDK:src/ApiException.php:64`).
- `PartnerFeedResponse::FEED_STATUS_*` — `ApiTest.php:301-437`; `Country::all()` — `ApiMocker.php:346`.

### 1.5 Scratch code (not shipped to production)

`U:app/Http/Controllers/JunkController.php` (route registered only outside production, `U:routes/tenant.php:70-75`) imports `Walmart\Apis\BaseApi`, `Walmart\ObjectSerializer`, `Walmart\Walmart` (`:47-49`) and calls `ObjectSerializer::deserialize` (`:642`). It carries **its own public copies** of `jsonEncodeXML`/`stripNamespacesXML` (`:691-731`); it does not call the SDK's protected ones. Not a stability constraint.

### 1.6 CA XML helpers: implicit dependency

usurper never names them, but every CA call in §1.2 returns XML that only deserializes because of the branch's changes (§3). If those changes regress, `json_decode` of raw XML yields `null`, the serializer returns `null` or a near-empty model, and the feed-status handling at `Api.php:582-628` (which calls `getFeedStatus()`, `getItemsReceived()`, `getItemDetails()`) breaks for CA accounts.

## 2. laravel-walmart-api

### 2.1 Classes subclassed and overridden

- `final class LaravelWalmartApi extends Walmart\Walmart` — `LWA:src/LaravelWalmartApi.php:12`. Calls the static `self::$provider($config, $clone)` for `marketplace|contentProvider|supplier` (`:72-76`, `:118`) → `SDK:src/Walmart.php:78-104`. The fluent accessors (`items()`, `auth()`, ...) resolve through `Walmart::__call` and `MarketplaceApi::$countryApiMap` (`SDK:src/Walmart.php:117`, `SDK:src/Apis/MP/MarketplaceApi.php:21-94`). Requires `Walmart` to stay non-final and abstract-extendable, and its constructor/static factories to keep `(Configuration $config, bool $clone = true)`.
- `class Configuration extends Walmart\Configuration` — `LWA:src/Configuration.php:8`:
  - `parent::__construct(array $options)` with camelCase keys converted from snake_case: `clientId, clientSecret, consumerId, privateKey, channelType, partnerId, accessToken, country` (`:23-28`, `:56-81`). These are exactly the SDK's `validateOptions` whitelist (`SDK:src/Configuration.php:542-558`); an unknown key throws `InvalidArgumentException`, so **adding** keys is safe and **removing or renaming** one breaks the package.
  - **Overrides the protected `sign(string $path, string $method, int $timestamp, string $query = ''): string`** and calls `parent::sign()` (`LWA:src/Configuration.php:40-47`; SDK `src/Configuration.php:572`). This is the single biggest internal dependency: changing the signature is a fatal error at class load.
  - `new AccessToken(string, Carbon)` (`LWA:src/Configuration.php:75`; SDK `src/AccessToken.php:12`, typed `DateTime`).

### 2.2 How Configuration, auth and credentials are built

- `Credentials::toApiConfiguration()` builds the package `Configuration` from DB columns `client_id, client_secret, consumer_id, private_key, channel_type, partner_id, country` plus a cached access token and expiry (`LWA:src/Models/Credentials.php:141-153`), then `setDebug()`/`setDebugFile()` from config (`:155-159`).
- **US (OAuth, client_credentials / refresh_token / authorization_code)**: `getAccessToken()` builds a bare `Configuration(clientId, clientSecret, country)`, calls `Walmart::marketplace($config)->auth()->tokenAPI($grantType, $accessCode, $redirectUrl, $refreshToken)` (`:284-297`; SDK `src/Apis/MP/US/AuthenticationApi.php:338`), and reads `OAuthToken::getRefreshToken/getAccessToken/getExpiresIn/getTokenType` (`:299-312`; SDK `src/Models/MP/US/Authentication/OAuthToken.php:164-251`). Token cached by credential id (`:353-374`).
- **CA (signature auth)**: token and expiry short-circuit to `null` for `Country::CA` (`:268`, `:329`); requests are signed via `Configuration::sign()` with `consumerId` + `privateKey` + `channelType`.
- `Credentials::applyTo(BaseApi)` (`:173-196`) reflects over **every public `set*` method** on the SDK `Configuration` and calls the matching `get*`. usurper does not call `applyTo` (grep of `app/` and `tests/`: no hits), but it is public package API. It tolerates new setters (errors are swallowed) but relies on getter/setter naming symmetry.
- Service provider binds each class in `API_CLASSES` to `new $cls(Configuration)` with a dummy config (`LWA:src/LaravelWalmartApiServiceProvider.php:19-31`) — needs `BaseApi::__construct(Configuration $config, ...)` (`SDK:src/Apis/BaseApi.php:66`) and `BaseApi::getConfig()` (`:79`, used by `applyTo`).

### 2.3 Class list and namespace-shape constraint

`LaravelWalmartApi::API_CLASSES` enumerates **45** API classes and the three providers `MP\MarketplaceApi`, `CP\ContentProviderApi`, `Supplier\SupplierApi` (`LWA:src/LaravelWalmartApi.php:19-76`). At boot, `register()` derives the country from the second-to-last namespace segment of each class and throws `InvalidArgumentException` if it is not in `Country::all()` (`LWA:src/LaravelWalmartApiServiceProvider.php:28`, `:77-86`). So:

- Removing an API class does not fail at boot (`::class` does not autoload), only when resolved; but the package's list should be updated with it.
- **Moving an API class out of a `...\{US|CA|MX}\` namespace segment breaks every app's boot.**

### 2.4 Other

- `Walmart\Enums\Country::{CA,US}` and `::all()` — `LWA:src/Models/Credentials.php:268,329,355,369`; migration `LWA:database/migrations/create_walmart_api_credentials_table.php:40-41`.
- Composer: `"highsidelabs/walmart-api": "^0.7.0"` (`LWA:composer.json`, v1.0.5). usurper satisfies it only through the alias `dev-canada-xml-compatibility as 0.7.2` (`U:composer.json:37`). **A package rename breaks this constraint**: the release needs either `"replace": {"highsidelabs/walmart-api": "self.version"}` in the SDK or a coordinated laravel-walmart-api release that requires the new name.
- No use of `ObjectSerializer`, models, or the XML helpers.

## 3. What `canada-xml-compatibility` adds over `main`

`git log origin/main..canada-xml-compatibility` = 13 commits; `git diff --stat` = 154 files. Hand-meaningful pieces:

| Change | Where | Consumer reliance |
| --- | --- | --- |
| `BaseApi::jsonEncodeXML()` / `stripNamespacesXML()` (protected) | `SDK:src/Apis/BaseApi.php:139-182`, template `resources/templates/BaseApi.hbs` | Behavior only (usurper CA calls). Names free to change. |
| Every generated API method: if response `Content-Type === 'application/xml'`, convert XML→JSON before `json_decode` | template `resources/templates/api.hbs:172,193`; regenerated into every `src/Apis/**` class | Behavior only. |
| `ObjectSerializer::isArrayableType()` (private) + wrap single XML child objects into arrays for `[]`-typed properties | `SDK:src/ObjectSerializer.php:405,539,580`; template `resources/templates/ObjectSerializer.hbs` | Behavior only (single-item CA feeds). |
| `customize-schemas.php`: for `ca` only, rename schema properties to their `xml.name` | `SDK:utils/customize-schemas.php` (`replaceComponentInlineSchemas($components, $country)`) | Behavior; changes CA model property names to match XML. |
| `customize-schemas.php`: preserve per-operation `security` entries | same file | Indirect (auth headers). |
| `replacements.json`: CA `GET /v3/ca/items/{sku}` returns `ItemResponses` as `application/xml`; `getAnItem` return type `ItemResponse` → `ItemResponses` | `resources/schemas/modifications/replacements.json`, `SDK:src/Apis/MP/CA/ItemsApi.php:772-776` | usurper wraps the result in `collect()`, so the class change is invisible to it. |
| `additions.json` emptied (US orders `hasMoreElements/soIndex/poIndex/partnerId/sellerId`) — the downloaded schemas already contain them, and re-adding duplicated them | `resources/schemas/modifications/additions.json` | None today; generated `src/Apis/MP/US/OrdersApi.php` still has the params on both branches. A future schema refresh must re-check this. |
| Schema refresh side effects on models, e.g. `PartnerFeedResponse.errors` → `error` (US/CA/MX), `Fulfillment\CurrencyType.unit` → `currencyUnit` | `src/Models/**` (~70 files) | usurper reads raw error bodies, not `getErrors()`; no hit. |
| `symfony/uid ^6.1` → `^7.1` | `SDK:composer.json` | usurper's Laravel needs it. |

Unverified: the XML branch matches `Content-Type` by **exact string** `application/xml`. If Walmart CA sends `application/xml;charset=UTF-8`, conversion is skipped and `json_decode` of XML returns `null`. I did not capture a live CA response header; a test with a recorded CA response should pin this.

## 4. Stability contract for the next release

### Must stay stable (breaks a consumer)

1. **Namespace** `Walmart\` and the FQCN shape `Walmart\Apis\{MP|CP|Supplier}\{US|CA|MX}\*Api` (§2.3).
2. `Walmart\Walmart`: non-final; `__construct(Configuration, bool $clone = true)`; static `marketplace|contentProvider|supplier(Configuration, bool)`; `__call` accessors `items|inventory|feeds|settings|auth` on `MP\MarketplaceApi`.
3. `Walmart\Configuration`: non-final; `__construct(array $options)` accepting the 8 keys in §2.1; **protected `sign(string, string, int, string = ''): string`**; `setDebug(bool)`, `setDebugFile(string)`; getter/setter name symmetry.
4. `Walmart\AccessToken::__construct(string, DateTime)`.
5. `BaseApi::__construct(Configuration, ...)`, `BaseApi::getConfig()`.
6. `MP\US\AuthenticationApi::tokenAPI(grantType, code, redirectUri, refreshToken)` → `OAuthToken` with the four getters. (The OAuth 2.0 work will likely **want** to change this; that change must ship with a laravel-walmart-api release.)
7. The 7 methods in §1.2, with US and CA arities no stricter than today.
8. Models: `BaseModel` (`ArrayAccess`, `JsonSerializable`, JSON `__toString`); `PartnerFeedResponse` (US, CA) getters and JSON keys in §1.3; the `FeedId` and `Inventory` classes in §1.4; `PartnerFeedResponse::FEED_STATUS_*`, `PartnerItemIngestionStatus::INGESTION_STATUS_*`.
9. `ObjectSerializer::deserialize($data, string $class, $headers)` (tests only, but public).
10. `ApiException` ctor `(message, code, headers, body)`, `getResponseBody()`, `getResponseHeaders()`.
11. `Enums\Country::{CA,MX,US}` and `::all()` (referenced from migrations).
12. CA XML **behavior** for `MP\CA\{Feeds,Inventory,Items}Api` responses.

### Free to change (no consumer reliance found)

- Names, visibility and implementation of `jsonEncodeXML`, `stripNamespacesXML`, `isArrayableType` (keep the behavior, e.g. move it into `ObjectSerializer` or a response decoder).
- `BaseApi` protected methods (`getDefaultHeaders`, `createHttpClientOption`, `writeDebug`), `HeaderSelector`, `Configuration` internals other than `sign()`, user agent, `validateOptions` (as long as the 8 keys stay accepted).
- Signatures and return types of every API method not in §1.2 (the other ~37 API classes are only listed by laravel-walmart-api, never called), including MX and Supplier/CP APIs.
- Every model not named above; schema refresh for APIs neither consumer calls.
- PHP floor, `phpseclib`, Guzzle constraints (subject to the Laravel 13 matrix, not to these consumers).

## 5. Side finding (outside this ticket)

`U:Api.php:testConnection()` always fails for CA accounts: `getAllFulfillmentCenters()` calls `->settings()` (`Api.php:650`, outside its `try`), but `MarketplaceApi` maps `settings` to US only (`SDK:src/Apis/MP/MarketplaceApi.php:92-94`), so `Walmart::__call` throws `RuntimeException`, which `testConnection` catches as `\Exception` and returns as an error (`Api.php:709-716`). Inferred from code; not reproduced against a CA account.
