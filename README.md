# Review Workspace Pro 3.8.0 for OpenCart 3.0.3.8

[Download installer](ReviewWorkspace-Pro-3_8_0.ocmod.zip)

## Installation and upgrade
Back up the store and database first. Replace any previous review_workspace_pro modification before uploading the new package. Remove the older review_workspace_editorial modification if upgrading from 3.5 through 3.7. Its drafts are not migrated. Use Extensions > Installer, then refresh Extensions > Modifications and clear the dashboard theme cache. Install the module under Extensions > Extensions > Modules if needed. Open it once to initialize the editorial table. Existing 3.3.x drafts and settings are preserved. Grant access and modify permissions for extension/module/review_workspace. Approval also requires catalog/review modify permission.

The module defaults to enabled on install and when upgrading an installation without a status setting. Use Enable or Disable in the workspace header. Disabling pauses new draft generation, editorial approvals and storefront display. It keeps settings, drafts and prior approvals. Enabling resumes display of previously approved content. Admin management stays available. The shortcut uses an OpenCart event plus a modification fallback. On upgrade open the module once with modify permission to register the event.

The top right dashboard shortcut opens the workspace. Use OpenRouter Settings to save and test a key. Automatic free is the default. A selected :free model is preferred. The generator never routes to paid models. Other actions, including Test Connection, use the settings you select.

## Manual generator
Choose 1 to 100 drafts total or per product. Requests handle one product and up to five drafts. Keep the tab open. Stop leaves completed requests saved. No automatic product-save trigger exists. Large queues can exceed free quotas. Invalid and duplicate replies may reduce the final count.

The generator uses the current catalog translation, up to 12,000 cleaned characters. Output language is configurable. A supporting phrase stays in the source language. The prompt uses plain editorial writing, without invented customer experiences. Verify all claims yourself.

## Diagnostics
The live panel shows server stages, total and request times, retries, counts and provider-reported token usage. Progress measures processed drafts including failures. Hosts that buffer responses may deliver several stages together. The model wait is timed, not a prediction. Use Open AI diagnostics or Activity Logs. ai_debug records model, batch, product, attempt, duration and error. Temporary failures get two additional attempts. Rate limits wait 30 seconds. Failed named models cool down for five minutes. Free model discovery is best effort. If no alternative is available the free router can select the same model again. Authentication failures require checking the API key. Browser transport failures are not retried automatically because the server may already have saved the request.

## Publication
Select new synthetic drafts and choose Approve and show in Reviews. Only clearly labeled text appears after the customer reviews on page one of the standard product Reviews tab. No sample names, dates or star ratings appear there. The native review table, counts and structured ratings remain unchanged. The output language must match the storefront language and the source product must still match. All stores sharing that product and translation can display it. Hide from Reviews reverses approval. Editing or rejecting a draft hides it. Legacy drafts without a source fingerprint cannot be published. Custom themes bypassing the standard review endpoint require integration.

Genuine feedback import, native review management, CSV export, usage and logs remain available. Keep API credentials and database backups private.
