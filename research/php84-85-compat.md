# PHP 8.4/8.5 and symfony 8 compatibility of the generated SDK

Answers [#6](https://github.com/tr3mulant/walmart-api-php/issues/6) (map: #4). Tree: `canada-xml-compatibility` @ `594cebcf`.
Run on 2026-12-11 with Docker `php:8.3-cli` (8.3.37), `php:8.4-cli` (8.4.28), `php:8.5-cli` (8.5.13), `composer:2`,
`openapitools/openapi-generator-cli:v6.6.0` and `:v7.28.0`. Nothing below is inferred where a command could answer it.

## Answer

| # | Finding | PHP | Where it comes from | Fixed by a generator bump? |
|---|---|---|---|---|
| 1 | **Fatal**: `src/Apis/MP/CA/EventsApi.php` won't compile: "A void function must not return a value" (line 799). The CA Events API can't be autoloaded at all. | every version (8.3, 8.4, 8.5; any PHP ≥ 7.1) | Template `resources/templates/api.hbs`: `*WithHttpInfo()` gets return type `void` when there is no `returnType`, but the `{{else}}` branch emits `return [null, $statusCode, $response->getHeaders()];` (template L109 vs L203). Hits the 2 CA Events operations without a response body. Also on `main`. | No: identical output from 6.6.0 and 7.28.0 |
| 2 | **Deprecated (8.4+)**: implicitly nullable parameter, 885 occurrences: `__construct(array $data = null)` in 883 models, plus `ClientInterface $client = null` and `HeaderSelector $selector = null` in `BaseApi`. | 8.4, 8.5 (0 on 8.3) | Templates `model_generic.hbs:112` and `BaseApi.hbs:63-64` | No: upstream fixed its own mustache templates (`?array $data = null` in v7.28.0, implicit in v6.6.0), but this repo renders its own handlebars templates via `--template-dir … --engine handlebars`, so upstream fixes never apply |
| 3 | Pre-existing (8.1+, not new in 8.4/8.5): `mb_strlen(null)` (31 models) and `preg_match(null)` (2) are deprecated, and `count(null)` is a TypeError (2 models: `CarrierQuoteRequestV2Wrapper`, `CreateInboundRequestDTO`), all in `listInvalidProperties()` when required fields are unset | 8.3, 8.4, 8.5 | Template `model_generic.hbs:151-187`: the null guard is only emitted for `{{#unless required}}` | No (custom template) |
| 4 | `symfony/uid ^7.1` keeps uid at 7.4 under Laravel 13, and **conflicts** as soon as anything needs `symfony/uid:^8.0`. The package is **unused**: no `Symfony\Component\Uid` reference in `src/`, `utils/` or `resources/templates/`; UUIDs come from `ramsey/uuid` (`BaseApi.php:93`). | n/a | Hand-written `composer.json` (bumped by hand in `594cebcf`). **Drift**: `resources/templates/composer.hbs` still says `^6.1` and `"php": "^8.0 \|\| ^8.1 \|\| ^8.2"`, so `composer generate` / `version-update` would regenerate a worse constraint | n/a: fix `composer.hbs` (drop `symfony/uid`) |
| 5 | Enum constants are **renamed** when regenerating with 7.28.0: `EventResponse::TYPE_FLASH` → `FLASH_FLASH`, `PromoItemResponse::EVENT_TYPE_FLASH` → `FLASH_FLASH`, etc. Breaking public API. | n/a | Generator version (7.x enum-naming change), not the templates | Introduced by the bump, so pin 6.6.0 or set the generator's enum-naming option before bumping (not verified which option restores the old names) |

Hand-written code (`src/AccessToken.php`, `src/Enums/*`, `src/Traits/HasResponseHeaders.php`, `utils/*.php`): **no findings**.
They lint clean and load without deprecations on 8.3/8.4/8.5. Vendor code (guzzle 7.18, psr7 2.13, ramsey/uuid 4.10,
phpseclib 3.0.59, symfony/uid 7.4.26) emitted no deprecations during the scan.

**Does regenerating with a current generator fix them?** No. Every PHP-level finding (1–3) lives in `resources/templates/*.hbs`,
which fully override the generator's bundled php templates. All of them reproduce unchanged with generator v7.28.0. The fix is
four template edits (`api.hbs` return path, `?array` in `model_generic.hbs`, `?ClientInterface`/`?HeaderSelector` in
`BaseApi.hbs`, null guards for required fields), then regenerate. Bumping the generator gains nothing for 8.4/8.5 and costs
the enum renames (finding 5).

**Does the dependency set resolve with Laravel 13?** Yes, today, on PHP 8.3, 8.4 and 8.5 (laravel/framework v13.46.0). But
symfony/uid stays on 7.4.26 while console/http-kernel go to 8.x, and forcing `symfony/uid:^8.0` fails. Laravel 13 accepts
`symfony/uid ^7.4.0 || ^8.0.0`, `ramsey/uuid ^4.7`, `php ^8.3`, so guzzle, psr7, ramsey/uuid and phpseclib are fine as-is.

**Tooling**: the post-process formatter (`php-cs-fixer` 3.95.33 from `require-dev ^3.9`) runs on 8.4 and 8.5.

## Evidence

### 1. Lint (`php -l`, E_ALL) across `src/` and `utils/` (950 files)

```sh
find src utils -name '*.php' | xargs -P8 -n20 sh -c 'php -d error_reporting=-1 -d display_errors=stderr -l "$@" 2>&1; true' _
```

- 8.3: 949 clean. `Fatal error: A void function must not return a value in src/Apis/MP/CA/EventsApi.php on line 799`.
- 8.4 / 8.5: the same fatal, plus `Deprecated: …::__construct(): Implicitly marking parameter $data as nullable is deprecated` per model.
- `utils/`: clean on all three.

Template source of the fatal (`resources/templates/api.hbs`):

```hbs
L109  …): {{#if returnType}}…{{else}}void{{/if}} {
L201  {{~else~}}
L203      return [null, $statusCode, $response->getHeaders()];
```

`grep -rn 'return \[null, \$statusCode' src` → only `src/Apis/MP/CA/EventsApi.php` (2 hits). `git show origin/main:src/Apis/MP/CA/EventsApi.php` has the same lines (734/783), so this predates the CA XML work.

### 2. Deprecation scan (autoload + instantiate every class)

A throwaway script (not committed) registers `set_error_handler` for E_ALL, requires `vendor/autoload.php` (from `composer install --no-dev`),
calls `class_exists()` on every `src/` class, and for each `ModelInterface` runs `new $class()`, `json_encode`, `(string)`,
`listInvalidProperties()`, plus `new Configuration([...])` and `ObjectSerializer::sanitizeForSerialization()`.
It skips `EventsApi.php` because of the fatal. 944 classes loaded, 881 models instantiated, on each version.

| | 8.3 | 8.4 | 8.5 |
|---|---|---|---|
| Implicit nullable param (compile-time) | 0 | 885 | 885 |
| `mb_strlen()` null arg | 31 | 31 | 31 |
| `preg_match()` null arg | 2 | 2 | 2 |
| `count(null)` TypeError | 2 | 2 | 2 |
| Anything from `vendor/` | 0 | 0 | 0 |

8.5 adds nothing over 8.4. A grep of `src/`, `utils/` and templates for 8.4/8.5 runtime deprecations (`curl_close`,
`setAccessible`, `__sleep`/`__wakeup`, `E_STRICT`, `E_USER_ERROR`, `lcg_value`, non-canonical casts, `utf8_encode`,
`str_getcsv`/`fputcsv` escape, `xml_set_object`, null array offsets) returned no hits.

### 3. Regenerate with generator 6.6.0 vs 7.28.0 (same templates)

`openapitools.json` pins `"version": "6.6.0"`. The latest release is `v7.28.0` (`gh api repos/OpenAPITools/openapi-generator/releases/latest`).
Regenerated the CA Events schema the way `utils/generate-apis.php` does (`--template-dir resources/templates --engine handlebars
--config resources/generator-config.json`), minus the php-cs-fixer post-process:

- Both versions: same `Fatal error: A void method must not return a value … EventsApi.php on line 797`, and the same 4 implicit-nullable deprecations.
- `diff -r`: besides the version banner, only the enum constant names change (finding 5).

Upstream's own php templates, for comparison (`modules/openapi-generator/src/main/resources/php/` at each tag):

| | v6.6.0 | v7.28.0 |
|---|---|---|
| `model_generic.mustache` ctor | `array $data = null` | `?array $data = null` |
| `api.mustache` ctor | `ClientInterface $client = null` | `?ClientInterface $client = null` |
| `composer.mustache` php | `^7.4 \|\| ^8.0` | `^8.1` |

So upstream did fix finding 2, but in templates this repo doesn't use. Port the change by hand.

### 4. Dependency resolution against Laravel 13

Scratch project with a path repo to the clone, pinned as `highsidelabs/walmart-api 0.7.2`, requiring `laravel/framework:^13.0`,
`composer update --dry-run` with `config platform.php` set per version:

| platform | laravel/framework | symfony/console | symfony/http-kernel | symfony/uid | guzzle / psr7 | ramsey/uuid | phpseclib |
|---|---|---|---|---|---|---|---|
| 8.3 | v13.46.0 | v7.4.26 | v7.4.26 | v7.4.26 | 7.18.0 / 2.13.7 | 4.10.0 | 3.0.59 |
| 8.4 | v13.46.0 | v8.0.15 | v7.4.26 | v7.4.26 | same | same | same |
| 8.5 | v13.46.0 | v8.2.1 | v8.2.1 | **v7.4.26** | same | same | same |

`composer require --dry-run symfony/uid:^8.0` on 8.5:

```
highsidelabs/walmart-api 0.7.2 requires symfony/uid ^7.1 -> found symfony/uid[v7.1.0-BETA1, ..., 7.4.x-dev] but it conflicts with your root composer.json require (^8.0).
```

laravel/framework v13.46.0 requires `php ^8.3`, `ramsey/uuid ^4.7`, `symfony/uid ^7.4.0 || ^8.0.0`.

## Implications for the release (#4)

- Template fixes 1–3 are prerequisites for an 8.4/8.5 CI matrix that fails on deprecations. Fix 1 is a live bug on every PHP version.
- Drop `symfony/uid` from `composer.hbs` and `composer.json`. Raise the `php` floor to match the CI matrix (Laravel 13 needs ≥ 8.3).
- Keep `openapitools.json` at 6.6.0 unless the schema refresh needs it. A bump is a breaking change to enum constants.
