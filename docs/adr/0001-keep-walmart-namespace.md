# Keep the `Walmart\` namespace after the rename

The package is renamed from `highsidelabs/walmart-api` to `tr3mulant/walmart-api` in v1.0.0, but its classes keep upstream's `Walmart\` root namespace rather than a vendor-scoped one like `Tr3mulant\WalmartApi\`. `Walmart\` breaks the PSR-4 convention that the top-level namespace names the publisher, and v1.0.0 was the one cheap moment to fix it, since consumers already change their require line in lockstep. We kept it anyway: renaming buys tidiness and protection from a collision nobody has seen, at the cost of a template change, a regenerate, edits to hand-written code and `utils/`, and `use` swaps in laravel-walmart-api and usurper. tr3mulant/inventory set the same precedent by keeping `Stevebauman\Inventory`.

## Consequences

- Renaming later needs another major version and another coordinated consumer release, so treat this as permanent.
- With no `replace` entry, Composer would let `highsidelabs/walmart-api` and `tr3mulant/walmart-api` be installed side by side, and their classes would silently collide. Nothing may require the old name once consumers cut over.
