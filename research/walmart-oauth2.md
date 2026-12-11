# Walmart OAuth 2.0 / App Store auth: what it requires of an API client

Research for [#5](https://github.com/tr3mulant/walmart-api-php/issues/5) (map [#4](https://github.com/tr3mulant/walmart-api-php/issues/4)).
Sources read 2026-12-11. SDK state is from branch `canada-xml-compatibility` at `594cebcf`.

## Answer in brief

- Solution providers must move from Delegated Access (seller-issued client ID/secret, `client_credentials`)
  to the **authorization-code grant** via the Walmart App Store. New Delegated Access keys: retired
  2026-07-30. Existing keys: stop working after 2027-04-30. [S1][S2]
- The client needs: one **app-level** client ID/secret (Basic auth on `/v3/token`), and **per seller**
  a `sellerId` plus a refresh token (1 year) from which it mints 15-minute access tokens. [S3][S4][S5]
- Token calls for `authorization_code` and `refresh_token` must carry `WM_PARTNER.ID: <sellerId>`. [S4][S5][S6]
- Business calls: `WM_SEC.ACCESS_TOKEN`, `WM_MARKET`, `WM_QOS.CORRELATION_ID`, `WM_SVC.NAME`;
  `WM_CONSUMER.CHANNEL.TYPE` optional. Signature headers are gone. [S7][S8]
- US and CA use the same flow; CA differs by `clientType=seller-ca` on authorize, `WM_MARKET: ca`,
  `WM_GLOBAL_VERSION: 3.1`, and a separate CA onboarding with new credentials. [S3][S5][S7]
- The SDK today does only `client_credentials` with a token cache keyed by client ID, has no way to
  send `WM_PARTNER.ID` to `/v3/token`, and still signs CA requests with consumer ID + private key.

## The flow (Marketplace, US and CA)

1. **Connect.** Seller clicks *Connect* on the provider's listing in Seller Center's App Store. Walmart
   opens the provider's login URL with a `walmartCallbackUri` parameter. [S5]
2. **Authorize.** Provider redirects the seller to `https://login.account.wal-mart.com/authorize`
   with all of: `responseType=code`, `clientId`, `redirectUri` (the registered Auth Callback URL),
   `clientType` (`seller` US, `seller-ca` CA, `seller-mx` MX), `nonce` (single use, redirect only),
   `state`. The page says "All parameters are mandatory unless specified as optional" and marks none
   optional. The docs also say login and callback URLs "might vary depending on applications". [S3][S5]
3. **Callback.** Walmart redirects to the Auth Callback URL with `code`, `type=auth`, `clientId`,
   `state`, `sellerId`. Client must check `state`. Store `sellerId` with the code. [S4][S5]
4. **Exchange.** `POST https://marketplace.walmartapis.com/v3/token`, form body
   `grant_type=authorization_code&code=…&redirect_uri=…` (must match a registered URI).
   Response: `access_token`, `refresh_token`, `token_type` (`Bearer`), `expires_in` (900). [S4][S6][S9]
5. **Refresh.** Same endpoint, `grant_type=refresh_token&refresh_token=…`. Response lists
   `access_token`, `token_type`, `expires_in`; no `refresh_token` is shown, so rotation is
   **not documented** (unverified either way). [S4][S5]
6. **Call APIs** with the access token in `WM_SEC.ACCESS_TOKEN`. [S7][S8]

### Token-call headers (`/v3/token`)

| Header | Required | Value |
| --- | --- | --- |
| `Authorization` | yes | `Basic base64(clientId:clientSecret)` of the **app** |
| `Content-Type` | yes | `application/x-www-form-urlencoded` |
| `WM_PARTNER.ID` | yes for `authorization_code` and `refresh_token` | seller ID from the callback |
| `WM_QOS.CORRELATION_ID` | yes | random GUID per call |
| `WM_SVC.NAME` | yes | e.g. `Walmart Marketplace` |
| `WM_MARKET` | optional, default `us` | `us`, `ca`, `mx` |
| `WM_CONSUMER.CHANNEL.TYPE` | optional | channel type from onboarding |

Sources: [S4][S5][S6]. The API reference marks `WM_PARTNER.ID` optional in the schema but "required
when grant_type: authorization_code and grant_type: refresh_token". [S6]

### Business-call headers

`WM_SEC.ACCESS_TOKEN` (bare token), `WM_MARKET` (`us|ca|mx|cl`), `WM_QOS.CORRELATION_ID`,
`WM_SVC.NAME`, and for Global/CA `WM_GLOBAL_VERSION: 3.1`; `WM_CONSUMER.CHANNEL.TYPE` optional.
Remove `WM_SEC.TIMESTAMP`, `WM_SEC.AUTH_SIGNATURE`, `WM_CONSUMER.ID`. [S7][S8][S10]
One example on [S9] shows the token value prefixed `Basic `; every other page uses the bare token.
Whether business calls under the App Store flow also need `WM_PARTNER.ID` is **not stated** in any
page read; treat as unverified.

### Lifetimes

Access token 15 min (`expires_in: 900`). Refresh token 1 year. [S1][S5][S9]

### Errors worth handling

401: token missing, malformed, expired, or from the other environment (sandbox vs production);
renew and retry. 403: token valid but app lacks scope for the endpoint. [S1]

## Per-seller vs app-level credentials

| | Delegated Access (today) | App Store / OAuth 2.0 |
| --- | --- | --- |
| Client ID/secret | issued **by each seller** to the provider | one pair **per app**, from the Solution Provider Center |
| Grant | `client_credentials` | `authorization_code`, then `refresh_token` |
| Per-seller secret material | the seller's client ID/secret | `sellerId` + refresh token (1 year) |
| Token cache key | client ID works (one ID per seller) | must be per seller (app client ID is shared) |
| Status | creation retired 2026-07-30; stop 2027-04-30 | the replacement |

Sources: [S1][S2][S10]. A seller's own key (not a provider) still uses `client_credentials`; that
path is unaffected. [S1][S8]

## US vs CA

- Same `/v3/token` endpoint and grants; CA is selected by `WM_MARKET: ca`. [S5][S7]
- Authorize with `clientType=seller-ca`. [S3][S5]
- CA must migrate to the **Global Marketplace APIs**: token auth, `WM_GLOBAL_VERSION: 3.1`, market
  `CA`. Existing CA credentials can't be reused; new keys come from the Developer Portal after a
  separate CA onboarding. For solution providers, "each seller must authorize or provide credentials
  for each market". No CA decommission date is published; legacy CA integrations work "until a
  decommission date is announced". [S7]
- No CA-specific App Store page was found (`/ca-marketplace/docs/authentication-authorization` is a
  404). The CA flow above is inferred from the US docs' `clientType`/`WM_MARKET` values and [S7];
  **unverified** against a CA-specific source.

## What the SDK does today

- `Configuration::getAccessToken()` (`src/Configuration.php`) always calls
  `AuthenticationApi::tokenAPI('client_credentials')` and caches the result in a **static** array
  keyed by `clientId`. With one app client ID for many sellers this cache would hand seller A's token
  to seller B.
- `AuthenticationApi::tokenAPI()` (`src/Apis/MP/US/AuthenticationApi.php`) already accepts
  `$code`, `$redirectUri`, `$refreshToken`, but their defaults are the doc **example values**
  (`'65CA5DA3…'`, `'https://example-client-app.com'`, `'APXcIoTpKMH9OQN.....'`), and the request
  builder adds every non-null one to the form. So every `client_credentials` call today also posts a
  fake `code`, `redirect_uri` and `refresh_token`.
- `/v3/token` sends only Basic auth plus `BaseApi::getDefaultHeaders()` (`WM_SVC.NAME`,
  `WM_QOS.CORRELATION_ID`, `WM_MARKET`, `WM_SEC.TIMESTAMP`). It can't send `WM_PARTNER.ID`:
  `utils/customize-schemas.php` strips that header from every operation, and the token operation's
  only security scheme is `basic`, so no `partnerId` scheme applies (the Supplier APIs get it via one).
- `OAuthToken` model already has `refreshToken`; `AccessToken` holds only token + expiry.
- MP US business APIs send `WM_SEC.ACCESS_TOKEN` (template `resources/templates/api.hbs`,
  `isBasicBearer`). MP CA APIs send `WM_SEC.AUTH_SIGNATURE`, `WM_CONSUMER.ID`,
  `WM_CONSUMER.CHANNEL.TYPE` and sign with `privateKey` (`Configuration::sign()`); there is no CA
  `AuthenticationApi`. The CA schemas predate the Global API (no `WM_GLOBAL_VERSION`).

## Implications for the spec (#12)

1. Configuration needs a per-seller identity (`sellerId`/partner ID) and a refresh token, and the
   token cache must key on (client ID, seller ID, market), or be injectable.
2. Fix the `tokenAPI` example defaults to `null` (schema/template fix, not a `src/` hand edit).
3. Send `WM_PARTNER.ID` on `/v3/token` for the two seller grants.
4. Expose the code exchange (step 4) as a public call; building the authorize URL is a small helper
   at most. Callback handling and refresh-token storage belong to the caller (usurper).
5. CA on OAuth means moving CA to the Global API (`3.1`) schemas: a schema refresh, not just auth.

## Sources

- [S1] Authentication & authorization (US): https://developer.walmart.com/us-marketplace/docs/authentication-authorization (updated 2026-10-26)
- [S2] Delegated access authorization: https://developer.walmart.com/us-marketplace/docs/delegated-access-authorization
- [S3] Log in and authorize app scope: https://developer.walmart.com/us-marketplace/docs/oauth-20-authorization-copy-1
- [S4] Transfer authorization and refresh token: https://developer.walmart.com/us-marketplace/docs/log-in-and-authorize-app-scope-copy
- [S5] OAuth 2.0 authorization overview: https://developer.walmart.com/doc/us/mp/us-mp-auth2/
- [S6] Token API reference: https://developer.walmart.com/api/us/mp/auth
- [S7] Global API migration FAQ (CA): https://developer.walmart.com/ca-marketplace/docs/global-api-migration-faq
- [S8] Global Marketplace authentication: https://developer.walmart.com/global-marketplace/docs/authentication
- [S9] Get an access token using Token API: https://developer.walmart.com/us-marketplace/docs/get-an-access-token
- [S10] OAuth authentication (seller FAQ): https://developer.walmart.com/us-marketplace/docs/oauth-authentication

Pages were read through a fetch tool that summarizes; quotes above are as returned, not checked
against the raw HTML.
