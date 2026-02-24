# TaxoAI for PrestaShop

Auto-categorize PrestaShop products and generate SEO content using AI.

[![CI](https://github.com/episuarez/taxoai-prestashop/actions/workflows/ci.yml/badge.svg)](https://github.com/episuarez/taxoai-prestashop/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

---

## What it does

TaxoAI analyzes your PrestaShop products and automatically:

- **Classifies products** into the Google Product Taxonomy with confidence scores
- **Generates SEO content** — optimized titles, meta descriptions, keywords with search volume
- **Detects attributes** — color, material, gender, style, and extra attributes
- **Analyzes product images** — detects visual attributes and flags poor backgrounds
- **Updates PrestaShop SEO fields** — `meta_title`, `meta_description`, and product tags
- **Maps to PrestaShop categories** — finds or creates categories from Google taxonomy
- **Creates product features** — auto-creates Color, Material, Gender, Style features
- **Bulk analysis** — process multiple products at once with AJAX progress tracking
- **Multi-language** — generate SEO content for each active language separately
- **Google Merchant Center ready** — stores Google category IDs for feed export

## Requirements

- PrestaShop 1.7+
- PHP 7.4+
- cURL extension
- A TaxoAI API key ([get one free](https://app.taxoai.dev))

## Installation

### From GitHub Releases

1. Download the latest `.zip` from [Releases](https://github.com/episuarez/taxoai-prestashop/releases)
2. In PrestaShop Back Office, go to **Modules > Module Manager > Upload a module**
3. Upload the zip and install

### Manual

1. Download or clone this repo
2. Rename the folder to `taxoai`
3. Upload it to `/modules/taxoai/` on your PrestaShop installation
4. Install from **Modules > Module Manager**

### Setup

1. Go to the module configuration page
2. Enter your API key (get one at [app.taxoai.dev](https://app.taxoai.dev))
3. Choose your language and preferences
4. Start analyzing products

## How it works

```
PrestaShop product ──> TaxoAI API ──> Google category + SEO + Attributes
                                             │
                          ┌─────────────────┼─────────────────┐
                          ▼                 ▼                 ▼
                    Product SEO       PS Categories     PS Features
                    meta fields       auto-mapped       auto-created
```

1. When you save a product (or click "Analyze Product"), the module sends product data to the TaxoAI API
2. The API returns a classification, SEO content, and detected attributes
3. If the confidence score meets your threshold, results are auto-applied
4. Everything is stored in the `taxoai_product_analysis` table

## Free tier

**25 products/month** — no credit card required.

Usage is verified server-side on every analysis. When you need more, upgrade at [taxoai.dev](https://taxoai.dev).

## Configuration

| Setting | Description | Default |
|---|---|---|
| API Key | Your TaxoAI API key | — |
| Language | Analysis language (es/en/pt) | `es` |
| Auto-analyze | Analyze on product save | Off |
| Confidence threshold | Minimum confidence to auto-apply | 0.7 |
| Update product name | Replace name with optimized version | Off |
| Update description | Replace product description | Off |
| Auto-map categories | Create PS categories from Google taxonomy | Off |
| Auto-create features | Create product features from attributes | Off |
| Analyze images | Send product images for visual analysis | Off |

## Hooks

| Hook | Action |
|---|---|
| `actionProductSave` | Auto-analyze on product save |
| `displayAdminProductsExtra` | Product tab with results and analyze button |
| `displayBackOfficeHeader` | Enqueue CSS/JS assets |

## Development

```bash
# Install test dependencies
composer install

# Run tests
composer test
```

## Module structure

```
taxoai/
  taxoai.php              # Main module class
  config.xml              # Module metadata
  classes/                 # API client, analyzers, mappers
  controllers/admin/       # AJAX controller
  sql/                     # Install/upgrade SQL
  views/
    templates/admin/       # Smarty templates
    css/                   # Admin styles
    js/                    # Admin scripts
  translations/            # i18n files
  tests/                   # PHPUnit tests
```

## License

MIT. See [LICENSE](https://opensource.org/licenses/MIT).

---

Built by [TaxoAI](https://taxoai.dev)
