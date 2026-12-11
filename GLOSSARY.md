# walmart-api

A PHP SDK for Walmart's seller and supplier APIs, generated from Walmart's OpenAPI specs.

## Authentication

**Delegated Access**:
The retiring way for a seller to authorize an app: the seller issues a key to the app. US keys stop working after 2027-04-30.
_Avoid_: client credentials auth, legacy auth

**App Store OAuth**:
The way a seller authorizes an app from now on: the seller grants consent in Walmart's App Store, and the app gets a refresh token for that seller.
_Avoid_: OAuth 2.0 (ambiguous; Delegated Access also uses an OAuth token endpoint), solution-provider auth

**App credentials**:
The app-level client ID and secret that one integration uses for every seller it serves.
_Avoid_: API keys, consumer credentials

**Seller connection**:
One seller's authorization of one app: the seller's `sellerId` plus the refresh token from App Store OAuth.
_Avoid_: account, tenant, partner

**Seller ID**:
Walmart's identifier for a seller, returned when the seller grants consent. Walmart's term for this value wins over the header's name (`WM_PARTNER.ID`).
_Avoid_: partner ID (that was the Supplier API's identifier)

## Markets

**Market**:
The Walmart marketplace a call targets (US, Canada, Mexico), fixed per seller connection.
_Avoid_: country, region

**Global API**:
Walmart's unified Marketplace API for Canada, Mexico and Chile, selected by a market header and authenticated with an OAuth access token. Outside the US it accepts only app-level client credentials, not App Store OAuth.
_Avoid_: international API

**Legacy CA API**:
Walmart Canada's market-specific API (`/v3/ca/...`), authenticated with request signatures and due to be decommissioned.
_Avoid_: Canada API (ambiguous with Global API for Canada)
