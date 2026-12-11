# OAuth design facts: Supplier/DSV auth, WM_PARTNER.ID, refresh tokens, token endpoint

Verification pass for the OAuth 2.0 design. Builds on `research/walmart-oauth2` (branch `research/walmart-oauth2`)
and `research/schema-drift` (branch `research/schema-drift`). Canada is out of scope.

Read 2026-12-11. Method: every developer.walmart.com page was fetched as raw Markdown (ReadMe serves
`<page>.md`), so quotes are verbatim, not summaries. Each page's `updatedAt` is from its front matter.
OpenAPI specs were fetched from `https://dash.readme.com/api/v1/api-registry/<uuid>`, uuids taken from the
`apiRegistries` array embedded in a reference page of each portal section (US: 28 files; Suppliers: 17 files).
The prior OAuth note's quotes came through a summarizing fetch tool; the ones re-used here were re-checked against
the raw Markdown.

**PROVEN** = stated in a current primary source quoted below. **UNPROVEN** = no current primary source states it.
"Documented" is not "observed": nothing here was tested against a live endpoint.

## Answers in brief

| # | Question | Answer | Status |
|---|---|---|---|
| 1 | Supplier/DSV API | Exists, under `/suppliers` (not `/us-marketplace`). Base URL `https://api-gateway.walmart.com`. Auth is `client_credentials` only, token in `WM_SEC.ACCESS_TOKEN`. No `WM_PARTNER.ID` on any DSV op or the supplier token op. | PROVEN |
| 1 | DSV affected by Delegated Access retirement? | No supplier page mentions Delegated Access; the retirement notice appears only on Marketplace pages. No page says suppliers are *exempt*. | UNPROVEN (no statement either way) |
| 2 | `WM_PARTNER.ID` on US business calls | Not listed. 0 of 235 operations across all 28 current US specs declare it (only `/v3/token` does). Auth guides list only `WM_SEC.ACCESS_TOKEN` for business calls. | PROVEN (not listed) |
| 3 | Refresh-token rotation | Documented refresh response has no `refresh_token`; spec says it is present only for `authorization_code`. Lifetime 1 year (365 days). Whether the lifetime slides on use: not stated. | PROVEN (as documented); live behavior UNPROVEN |
| 4 | Error for expired/revoked refresh token | Not documented anywhere. Token spec lists only a `200` response. No `invalid_grant` in any doc, spec, or Postman collection read. | UNPROVEN |
| 5 | `/v3/token` headers and params | See table below. Prior research confirmed, with two corrections. | PROVEN |
| 6 | Delegated Access dates | Creation retired 2026-07-30; existing keys work until end of 2027-04-30. US only. | PROVEN |

## 1. Supplier / Drop Ship Vendor (DSV) APIs

### Where it lives

The portal has a separate **Suppliers** section. `https://developer.walmart.com/sitemap.xml` lists 213 `/suppliers/` URLs
(vs 851 `/us-marketplace/`), so the API is absent from `/us-marketplace/reference` by design, not removed.

- Hub: https://developer.walmart.com/suppliers
- DSV FAQ: https://developer.walmart.com/suppliers/docs/drop-ship-vendors (updatedAt 2026-05-08)
  > "These endpoints can only be used for items fulfilled through drop ship vending (DSV). They will only be accessible to
  > suppliers with an active and signed drop ship vending (DSV) agreement with Walmart."

### Endpoints (current specs vs this repo)

Supplier `apiRegistries` (from https://developer.walmart.com/suppliers/reference/getlagtime) include
`cost-management.json` (`rlke3nmhf3cn98`), `inventory-management.json` (`5rys2smlts0gdt`),
`lag-time-management.json` (`2j1yv1smj1lcy8h`), `authentication-management.json` (`1xa5z9tmt93wyk4`),
`dsv-order-management.json` (`g05h25mj1ldatv`), plus 12 others. All servers: `https://api-gateway.walmart.com` (prod),
`https://sandbox.walmartapis.com` (sandbox).

| Repo class / method | Repo call | Current spec op | Match |
|---|---|---|---|
| `DSVCostApi::updateBulkCost` | `POST /v3/feeds` | Cost Management `POST /v3/feeds` (`feedType=Cost`) | yes |
| `DSVInventoryApi::getInventoryForAnItem` | `GET /v3/inventory` | `GET /v3/inventory` (`getInventory`) | yes |
| `DSVInventoryApi::getMultiNodeInventoryForSkuAndAllShipnodes` | `GET /v3/inventories/{id}` | `GET /v3/inventories/{id}` (`getSingleItemInventory`) | yes |
| `DSVInventoryApi::updateBulkInventory` | `POST /v3/feeds` | `POST /v3/feeds` (`postBulkUpdateInventory`) | yes |
| `DSVInventoryApi::updateInventoryForAnItem` | `PUT /v3/inventory` | **`PUT /v3/inventory/update`** (`putUpdateInventory`) | **path changed** |
| `DSVLagTimeApi::getLagTime` | `GET /v3/lagtime` | `GET /v3/lagtime` (`getLagTime`) | yes |
| `DSVLagTimeApi::updateLagTimeBulk` | `POST /v3/feeds` | `POST /v3/feeds` (`postUpdateLagTime`) | yes |

Current inventory spec also has `POST /v3/reports`, `GET /v3/reports/reportRequests/{requestId}`,
`GET /v3/reports/downloadReport`, `GET /v3/feeds/{feedId}` (not in the repo's DSV Inventory class).

DSV Cost is beta and gated. https://developer.walmart.com/suppliers/docs/cost-api-overview-beta (updatedAt 2026-04-12):
> "This API is a beta release. You must request approval to use this API."

https://developer.walmart.com/suppliers/docs/request-approval-to-use-cost-api:
> "Using the Cost API requires approval from the user's Walmart category manager. The Cost API returns an error if used without approval."

### Authentication today: `client_credentials`, token header, no partner header

https://developer.walmart.com/suppliers/docs/authentication-management (updatedAt 2026-08-12):
> "Use the **Authentication Management API** API to create an access token with the `client_credentials` grant."
>
> "Production: `https://api-gateway.walmart.com`" / "Sandbox: `https://sandbox.walmartapis.com`"
>
> "Audience: First‑party suppliers and their solution providers"
>
> "4. Use the token in subsequent API calls in the `WM_SEC.ACCESS_TOKEN` header, until it expires."
>
> "Create the Client ID and Client Secret values on the **API keys** page." (via Developer Portal → My Account → 1P Supplier)

Its token header table lists exactly: `Authorization` (Yes), `WM_QOS.CORRELATION_ID` (Yes), `Content-Type` (Yes),
`Accept` (No), `WM_CONSUMER.CHANNEL.TYPE` (No), `WM_MARKET` (Conditional, "Required for suppliers to the Canada market").
No `WM_PARTNER.ID`, no `WM_SVC.NAME`.

Current supplier auth spec (`authentication-management.json`): `grant_type` `"enum": ["client_credentials"]`;
security schemes `basicAuth` and `oauth2ClientCredentials` with `"tokenUrl": "https://api-gateway.walmart.com/v3/token"`.
There is no `authorization_code` or `refresh_token` grant for suppliers.

Supplier OAuth replaced signatures. https://developer.walmart.com/suppliers/page/api-deprecation-reminder-may-2024:
> "The 1P Supplier APIs have transitioned to OAuth standard token-based authentication, starting July 2023. Please ensure all
> APIs are changed to token based authentication. Any APIs that still have legacy digital signature-based authentication
> (using a consumer ID private key value to generate a digital signature) could create an API request failure."

Header params of every DSV op in the current specs (`required` in parens):

| Op | Headers |
|---|---|
| `GET /v3/inventory`, `GET /v3/inventories/{id}`, `PUT /v3/inventory/update`, `GET /v3/lagtime` | `Accept` (no), `WM_CONSUMER.CHANNEL.TYPE` (no), `WM_QOS.CORRELATION_ID` (yes), `WM_SEC.ACCESS_TOKEN` (yes) |
| `POST /v3/feeds` (inventory, lag time, cost) | same plus `Content-Type` (yes) |
| supplier `POST /v3/token` | `Accept` (no), `Authorization` (yes), `WM_QOS.CORRELATION_ID` (yes), `Content-Type` (yes), `WM_CONSUMER.CHANNEL.TYPE` (no), `WM_MARKET` (no) |

The string "partner" appears in `cost-management.json`, `lag-time-management.json` and `authentication-management.json`
0 times; in `inventory-management.json` and `feed-management.json` only as "Walmart Partner Support" in prose.

**`WM_PARTNER.ID` for DSV: not used. PROVEN (not listed in any current supplier spec or guide).** The value question
is moot. For contrast, this repo's `DSVCostApi` still sends `WM_PARTNER.ID` (from a `partner` API key),
`WM_SEC.AUTH_SIGNATURE` and `WM_CONSUMER.ID`: the 2024 signature model the supplier docs say "could create an API request failure".

Minor doc inconsistency: the Cost overview header table lists `WM_SVC.NAME` as required; the Cost spec does not list it.

### Delegated Access and suppliers

UNPROVEN either way. Searches of all supplier docs, references and announcements fetched (20+ pages) found no mention of
"Delegated", "authorization_code" or "App Store". The retirement notice exists only at
https://developer.walmart.com/us-marketplace/docs/delegated-access-authorization (Marketplace). Supplier keys come from
"My Account → 1P Supplier → API keys", a different path from Marketplace "Add New Key For A Solution Provider".
That points to "not affected", but no page says so.

## 2. `WM_PARTNER.ID` on US Marketplace business calls

**Not listed. PROVEN as "not listed"**; no source says it is forbidden or ignored.

Specs: all 28 current US registries (list from https://developer.walmart.com/us-marketplace/reference/tokenapi; 27 JSON +
`simulations-api.yaml`). Across 235 operations, header `WM_PARTNER.ID` appears once: `POST /v3/token`. Header tally of the
most common: `WM_SVC.NAME` (231 ops required), `WM_QOS.CORRELATION_ID` (223 required), `WM_CONSUMER.CHANNEL.TYPE` (206 optional),
`WM_SEC.ACCESS_TOKEN` (180 required). Spot checks:

| Spec | Op | Headers |
|---|---|---|
| Item Management (`206d9amt1yl57f`) | `GET /v3/items` | `WM_SEC.ACCESS_TOKEN` (req), `WM_CONSUMER.CHANNEL.TYPE` (opt), `WM_QOS.CORRELATION_ID` (req), `WM_SVC.NAME` (req) |
| Inventory Management (`22eckdhmr9igu74`) | `PUT /v3/inventory` | same plus `WM_SANDBOX` (opt) |
| Feed Management (`1ll8566gmsf4pry5`) | `GET /v3/feeds`, `GET /v3/feeds/{feedId}` | same four |
| Order Management (`1n18gg21mvzs3l7k`) | `GET /v3/orders` | `WM_SEC.ACCESS_TOKEN`, `WM_SVC.NAME`, `WM_QOS.CORRELATION_ID` (req), `WM_SANDBOX` (opt) |

Only exception found: Payments (`2ey1umu35ckzn`) `GET /v1/settings/gettaxformprofile` and `/downloadtaxformprofile` require a
header spelled **`WM_PARTNER_ID`** (underscore), described "The partner (seller) identifier registered in Walmart Marketplace."
Not part of the items/inventory/feeds/orders surface.

The same Payments spec's `accessToken` scheme says the opposite for the one OAuth-specific endpoint it documents:
> "For the PSP risk signals endpoint, the token is seller-scoped and obtained through the Solution Provider authorization-code
> flow. ... Walmart derives the seller identity from the token, so do not include a seller identifier in the request."

Guides: https://developer.walmart.com/us-marketplace/docs/oauth-authentication (updatedAt 2026-04-12):
> "For all other API headers: Remove these header parameters: WM\_SEC.TIMESTAMP, WM\_SEC.AUTH\_SIGNATURE, WM\_CONSUMER.ID.
> Add this header parameter for authorization: WM\_SEC.ACCESS\_TOKEN"

https://developer.walmart.com/us-marketplace/docs/oauth-20-authorization (updatedAt 2026-07-30) lists `WM_PARTNER.ID` only in
the Step 3a and 3c token-request tables, nowhere for business calls.

## 3. Refresh tokens: rotation and lifetime

**Lifetime: 1 year. PROVEN.** Current US Auth spec (`a9esg267mowj5di6`), `tokenAPI` description:
> "**Token Lifetimes** Access Token: 15 minutes (900 seconds); Refresh Token: 1 year (365 days)"

https://developer.walmart.com/us-marketplace/docs/get-an-access-token (updatedAt 2026-07-30):
> "Refresh Token: 1 year (365 days)" ... "Refresh tokens remain valid for a year."

**Rotation: documented as no new refresh token. PROVEN as documented; actual server behavior UNPROVEN.**
Spec `200` schema, property `refresh_token`:
> "Refresh token which should be used to refresh access token, to obtain a new access token without user interaction.
> This field is present in response when **grant_type: authorization_code**."

Spec example `refreshTokenRes`: `{"access_token": "...", "token_type": "Bearer", "expires_in": 900}` (no `refresh_token`).
https://developer.walmart.com/us-marketplace/docs/oauth-20-authorization Step 3d:
> "The response includes access\_token, token\_type and expires\_in in JSON format."

Whether the 1-year clock starts at issue or resets on each refresh: **UNPROVEN** (no source says). A client should still
store a `refresh_token` if one ever appears in a refresh response; the schema allows the field.

## 4. Expired or revoked refresh token: error response

**UNPROVEN.** Nothing documents it.
- Current US Auth spec, `POST /v3/token` `responses`: only `200`.
- `invalid_grant`, `invalid_client`, "revoke", "rotat" appear 0 times in all 28 US specs, all supplier specs fetched, and all
  docs fetched. The US Auth Postman collection (`34477757-cbd68ac4-01ab-4f65-a92e-be61000b9207`, Walmart's official workspace)
  has only `200` examples.
- Closest general guidance, https://developer.walmart.com/us-marketplace/docs/authentication-authorization (updatedAt 2026-10-26):
  > "401 (invalid/expired) - The access token is missing, malformed, expired, or was created for a different environment."

  That is about access tokens on business calls, not refresh tokens.
- https://developer.walmart.com/us-marketplace/docs/error-codes lists `UNAUTHORIZED` 401 "Missing or expired OAuth token, or
  wrong scopes". Again business calls.
- The only token-endpoint error body published anywhere is the supplier one
  (https://developer.walmart.com/suppliers/docs/authentication-management), for bad Basic auth:
  ```json
  {"error":[{"code":"UNAUTHORIZED.GMP_GATEWAY_API","field":"UNAUTHORIZED","description":"Unauthorized",
    "info":"Unauthorized token or incorrect authorization header. Verify correct format: Authorization: Basic Base64Encode(clientId:clientSecret).",
    "severity":"ERROR","category":"DATA","causes":[],"errorIdentifiers":{}}]}
  ```
  Walmart's error format is this `{"error":[{code,...}]}` array, not RFC 6749 `{"error":"invalid_grant"}`. Whether the
  Marketplace `/v3/token` uses it for a bad refresh token is unknown. Design implication: classify "re-auth needed" from
  observed responses (sandbox test), not from an assumed `invalid_grant`.

## 5. `/v3/token` for `authorization_code` and `refresh_token`

Endpoint: `POST https://marketplace.walmartapis.com/v3/token` (sandbox `https://sandbox.walmartapis.com/v3/token`). Spec servers;
sandbox URL also in https://developer.walmart.com/us-marketplace/docs/app-registration-and-approval-process-for-publishing-to-app-store.

Headers (current spec `a9esg267mowj5di6` and guide https://developer.walmart.com/us-marketplace/docs/oauth-20-authorization Steps 3a/3c):

| Header | Spec `required` | Spec text / guide text | Value |
|---|---|---|---|
| `Authorization` | true | "Use a Basic Authorization header by Base64-encoding the Client ID and Client Secret" | `Basic base64(appClientId:appClientSecret)` |
| `Content-Type` | true | | `application/x-www-form-urlencoded` |
| `WM_QOS.CORRELATION_ID` | true | "Use a randomly generated GUID" | GUID |
| `WM_SVC.NAME` | true | | e.g. `Walmart Marketplace` |
| `WM_PARTNER.ID` | false | spec: "This field is required when `grant_type` is `authorization_code` or `refresh_token`." Guide 3a: "SellerId received with authorization code in step 5." | callback `sellerId` |
| `WM_CONSUMER.CHANNEL.TYPE` | false | "Use the Consumer Channel Type received during onboarding." | optional |
| `WM_MARKET` | **not in spec** | guide only: "Optional. Default: us (USA) Available marketplace location: us (USA), mx (Mexico) or ca (Canada)" | `us` |
| `Accept` | not in spec | guides' curl samples send `accept: application/json` | `application/json` (spec also defines an XML 200) |

Form body (spec: `required: ["grant_type"]`, `grant_type` enum `authorization_code | refresh_token | client_credentials`):

| Grant | Fields | Spec text |
|---|---|---|
| `authorization_code` | `grant_type`, `code`, `redirect_uri` | `code` "required when **grant_type: authorization_code**"; `redirect_uri` "must exactly match one of the URIs registered for your client app" |
| `refresh_token` | `grant_type`, `refresh_token` | "This field is required when **grant_type: refresh_token**." |

Response 200 (JSON): `access_token`, `token_type` (`Bearer`), `expires_in` (900) required; `refresh_token` only for
`authorization_code`. XML variant uses `accessToken`, `tokenType`, `expiresIn`, `refresh_token`.

Sandbox: the app-registration page says to use "Sandbox credentials (Client ID, Client secret, Refresh token, and WM Partner ID)"
with the refresh flow, so sandbox exercises `WM_PARTNER.ID` too.

### Corrections to the prior research

1. **`WM_MARKET` is not in the current spec** for `/v3/token`; it is only in the guide tables. Prior note listed it as if both.
2. **https://developer.walmart.com/us-marketplace/docs/get-an-access-token has wrong samples; don't copy them.** Its
   authorization-code curl sends no `Authorization` and no `WM_PARTNER.ID`. Its "Refresh the access token" sample sends
   `--data grant_type=client_credentials` plus `code`, `redirect_uri` and `refresh_token`. It also says
   "Add `WM_SEC.ACCESS_TOKEN: Basic <access_token>` to every request", contradicting every spec's bare token
   (e.g. `/v3/token/detail` example `"eyJraWQiOiIzZjVhYTFmNS1hYWE5LTQzM....."`). The spec and the Step 3a/3c tables agree with each
   other; follow them.
3. The prior note's source slugs moved: `oauth-20-authorization-copy-1` → `log-in-and-authorize-app-scope`,
   `log-in-and-authorize-app-scope-copy` → `transfer-authorization-and-refresh-token`, `/doc/us/mp/us-mp-auth2/` → `oauth-20-authorization`,
   `/api/us/mp/auth` → `/us-marketplace/reference/tokenapi` (all redirect).

The spec still carries the example values as `default`s for `code` (`65CA5DA313A549D49D15D3119D9AD85D`), `redirect_uri`
(`https://example-client-app.com`), `refresh_token` (`APXcIoTpKMH9OQN.....`). That is the root of the SDK's fake form fields.

## 6. Delegated Access dates

**PROVEN, unchanged.** https://developer.walmart.com/us-marketplace/docs/delegated-access-authorization (updatedAt 2026-10-26):
> "**Action required:** The ability for approved Solution Providers to create new Delegated Access keys was retired on
> **July 30, 2026**. Existing Delegated Access keys will continue to work until the end of **April 30, 2027**."
>
> "After that date, all Delegated Access keys will stop functioning."
>
> "No. As part of this transition, the Delegated Keys section will be removed from the Developer Portal."

Same dates at https://developer.walmart.com/us-marketplace/docs/authentication-authorization (updatedAt 2026-10-26):
> "new Delegated Access keys can no longer be created, and existing keys will stop functioning after April 30, 2027."

Scope: US. https://developer.walmart.com/global-marketplace/docs/delegated-access-auth (updatedAt 2026-10-26):
> "Delegated Access is no longer supported for new solution providers for US market."

(Its non-US text is left to the Canada ticket.)

## Sources

- US docs (raw `.md`): `/us-marketplace/docs/` `authentication-authorization`, `delegated-access-authorization`,
  `oauth-20-authorization`, `transfer-authorization-and-refresh-token`, `log-in-and-authorize-app-scope`, `get-an-access-token`,
  `oauth-authentication`, `error-codes`, `app-registration-and-approval-process-for-publishing-to-app-store`
- US reference: https://developer.walmart.com/us-marketplace/reference/tokenapi
- US specs: `https://dash.readme.com/api/v1/api-registry/<uuid>`, 28 uuids from the tokenapi page's `apiRegistries`
  (Auth `a9esg267mowj5di6`, Items `206d9amt1yl57f`, Inventory `22eckdhmr9igu74`, Feeds `1ll8566gmsf4pry5`, Orders `1n18gg21mvzs3l7k`, Payments `2ey1umu35ckzn`)
- Supplier docs: `/suppliers/docs/` `authentication-management`, `authentication-authorization`, `authentication-onboarding-troubleshooting`,
  `drop-ship-vendors`, `cost-api-overview-beta`, `request-approval-to-use-cost-api`; `/suppliers/page/api-deprecation-reminder-may-2024`,
  `/suppliers/page/item-setup-maintenance-by-product-type-new-authentication-sandbox`
- Supplier reference: `/suppliers/reference/` `postcreateanaccesstoken`, `getinventory`, `getsingleiteminventory`, `putupdateinventory`,
  `postbulkupdateinventory`, `getlagtime`, `postupdatelagtime`, `dsv-cost`
- Supplier specs: registry uuids `1xa5z9tmt93wyk4` (auth), `rlke3nmhf3cn98` (cost), `5rys2smlts0gdt` (inventory), `2j1yv1smj1lcy8h` (lag time),
  `16bv04g711mj1lbw43` (feeds), `g05h25mj1ldatv` (DSV orders)
- Global: https://developer.walmart.com/global-marketplace/docs/delegated-access-auth
- Postman: https://www.postman.com/_api/workspace/e352a845-5a81-4cbe-9122-9b33bac31bf3, collection `34477757-cbd68ac4-01ab-4f65-a92e-be61000b9207`
- Index: https://developer.walmart.com/sitemap.xml
- Repo: `src/Apis/Supplier/US/DSV{Cost,Inventory,LagTime}Api.php`, `src/Apis/Supplier/SupplierApi.php`
