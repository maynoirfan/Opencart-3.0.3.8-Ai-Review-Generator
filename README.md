# Review Workspace Pro

**OpenCart 3.0.3.8** · **Version 3.5.0** · **OCMOD** · **OpenRouter**

Generate short product reviews from catalog descriptions, compare each draft with its supporting passage, and choose what appears on your storefront.

Published reviews appear below the product description with the label **AI-generated product review**. They stay separate from customer submissions and do not affect star ratings. Storefront visits never trigger AI requests.

[Build the installer](#build-the-installer) · [Install](#install) · [Generate reviews](#generate-reviews) · [Run tests](#run-tests)

## Build the installer

This repository contains the extension source. From the root of a Git clone, run the following command to package the committed version.

```sh
git archive --format=zip --output=ReviewWorkspace-Pro-3.5.ocmod.zip HEAD install.xml upload
```

If you downloaded the source from GitHub, extract it first. Select [install.xml](install.xml) and the [upload](upload/) folder together, compress them into a ZIP, and name it `ReviewWorkspace-Pro-3.5.ocmod.zip`. Both entries must be at the top level of the ZIP.

## Install

Start on a staging copy and back up the store files and database. The module needs PHP cURL, outbound HTTPS to OpenRouter, writable OpenCart storage and cache directories, and permission to create its database tables.

1. In OpenCart admin, open **Extensions → Installer** and upload the OCMOD ZIP.
2. Open **Extensions → Modifications**, verify that **Review Workspace Pro - AI product reviews** is enabled, and click **Refresh**. Clear the theme cache from the dashboard.
3. Open **Extensions → Extensions → Modules**. Find **Review Workspace Pro 3.5 - Bulk AI Reviews**, install it if needed, and click **Edit**.
4. In **OpenRouter Settings**, save your API key and select **Test AI connection**. Automatic Free is the default on a new installation. Check the paid request setting before starting a batch.

The module can show **Disabled** until you publish the first editorial review. No layout assignment is required.

### Admin permissions

| Task | Permissions |
| --- | --- |
| Generate and edit drafts | Access and modify `extension/module/review_workspace`, plus access to `catalog/product` |
| Publish or hide editorial reviews | Draft permissions plus modify `catalog/product` |
| Import and moderate customer feedback | Access and modify both `extension/module/review_workspace` and `catalog/review` |

## Generate reviews

1. Open **Bulk AI Reviews**. Choose a catalog language and filter by category, product name, or model.
2. Select up to 25 products, confirm permission to send their descriptions to OpenRouter, and click **Generate selected drafts**. Keep the tab open.
3. Read the supporting passage alongside each draft. Check the facts and language, then save any edits. An exact quote confirms that the passage exists, but you still need to verify the claims.
4. Click **Publish** for each approved draft. Check the product page in the selected language. Publication applies to every store that carries the product in that language.

| Behavior | Details |
| --- | --- |
| Input | The product name, language code, and cleaned description. Empty descriptions and those over 12,000 characters are skipped. |
| Draft length | The model targets 12–30 words. The extension rejects drafts over 35 words or 240 characters. |
| Batch processing | One request per product with a three-second pause. Three consecutive failures stop the batch. |
| Revisions | Each product has one draft per language. Regeneration replaces an unpublished draft. Use **Hide** before regenerating a published review. |
| Catalog changes | A review stays hidden while its source description differs from the approved version. |

### Customer feedback and privacy

Use **Review Composer** for genuine feedback with the customer's actual name, rating, date, and permission. Review and approve the final wording before publishing to OpenCart's native review table. If you use AI copyediting, remove personal information first and obtain permission for external processing.

OpenCart stores the OpenRouter key in plain text in the settings table. Restrict admin and backup access. Keep credentials, database exports, and customer content out of Git and issue reports.

## Troubleshooting

- **Missing storefront review** — Check the product language, publication status, and source description. Refresh modifications and the theme cache. Custom themes and controllers must render the standard product description for the OCMOD insertion to appear.
- **Interrupted customer import** — If an entry remains in `publishing`, check the native review list before retrying to avoid duplicates.
- **Disable storefront display** — Disable the modification and refresh modifications and theme caches. This preserves saved drafts and customer reviews. Remove the API key in settings if you no longer need it.

## Run tests

Use PHP 8.1 with PDO SQLite, SimpleXML, and the vendor files from OpenCart 3.0.3.8. Pass the directory containing OpenCart's `admin/`, `catalog/`, and `system/` folders.

```sh
php tests/run.php /path/to/opencart/upload
```

The [test suite](tests/run.php) uses an in-memory database and simulated OpenRouter replies. It checks permissions, description handling, publication rules, customer imports, Twig rendering, and the OCMOD insertion point. Test a live API request and your own theme on staging before deployment.
