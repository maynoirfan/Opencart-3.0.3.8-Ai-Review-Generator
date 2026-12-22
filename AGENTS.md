# Review Workspace Pro 3.8.0

Maintain the 3.3 workflow with labeled editorial approval. Keep the existing rw_draft and rw_log schemas and settings keys. Never send generated content to native customer reviews. Allow 1 to 100 per queue or product. Keep approvals bound to the saved text and source, and synthetic ratings out of customer scores. Test dashboard and catalog OCMOD targets. Validate one product per free-model request, its reference, current source and evidence before writing.

Test with PHP 8.1 using php tests/run.php OC_ROOT VENDOR_DIR TEMP_DIR then node tests/queue.js TEMP_DIR/generator.js. Use a dedicated temporary directory. Lint all PHP and rendered JavaScript. Package install.xml and upload/ at the ZIP root. Preserve the original archive and avoid mixing this edition with the storefront edition.
