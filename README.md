# Review Workspace Pro 3.8.11 for OpenCart 3.0.3.8

[Download installer](ReviewWorkspace-Pro-3_8_11.ocmod.zip)

## Installation and upgrade

For existing **3.3.3 or 3.8.0 through 3.8.7** installations, the OCMOD operations are unchanged. Back up your module and replace the files under upload/admin in your actual admin directory. Refresh the theme cache, reload the workspace and confirm the selected model before starting. No database migration is required.

For a full installer upgrade, back up the store and database first. Replace any previous review_workspace_pro modification before uploading the new package. Remove the older review_workspace_editorial modification if upgrading from 3.5 through 3.7. Its drafts are not migrated. Use Extensions > Installer, then refresh Extensions > Modifications and clear the dashboard theme cache. Install the module under Extensions > Extensions > Modules if needed. Open it once to initialize the editorial table. Existing 3.3.x drafts and settings are preserved. Grant access and modify permissions for extension/module/review_workspace. Approval also requires catalog/review modify permission.

The module defaults to enabled on install and when upgrading an installation without a status setting. Use Enable or Disable in the workspace header. Disabling pauses new draft generation, editorial approvals and storefront display. It keeps settings, drafts and prior approvals. Enabling resumes display of previously approved content. Admin management stays available. The shortcut uses an OpenCart event plus a modification fallback. On upgrade open the module once with modify permission to register the event.

## Choose a model

Open Review Workspace Pro from the admin dashboard. In OpenRouter Settings, save the API key. Paste a specific paid or free model ID, or click **Fetch models** to load the account list, select an ID and save. Test AI connection sends a small request to the saved model and accepts either a string reply or content parts. Your OpenRouter guardrails, permissions and credit limits still apply. Requests can incur charges even when a draft is rejected. Hosts with a short PHP time limit need enough runtime for the 90-second OpenRouter timeout.

If 3.3.3 used an automatic router, the model field starts blank. Existing named IDs stay selected. Test, copy editing and generation use the same saved model. Automatic model selection and switching are disabled. A queue stops if the saved ID changes. Fetching the model list is optional. Only models that report structured output support in the fetched account list receive a JSON schema.

## Manual generator
Choose 1 to 100 drafts total or per product. Each request handles one product and one language. The default is one draft per request. Group up to five to reduce calls. Check the planned request count before starting. Every item in a group must pass validation before saving starts. Duplicates of saved reviews are skipped. Keep the tab open. Stop leaves completed requests saved. No automatic product-save trigger exists.

The generator uses the current catalog translation, up to 12,000 cleaned characters. Output language is configurable. The default length is short. A supporting phrase stays in the source language. Drafts name the selected product or a catalog detail, lead with a fact a shopper can use, and preserve qualifications from the catalog. Review every claim before approving the draft. Approved storefront text stays labeled as an AI-generated editorial review.

Before saving, the generator checks indexed exact matches and compares the full wording of up to 100 recent drafts and 100 recent customer reviews for that product. It counts rejected matches under Duplicates. A repeated catalog excerpt alone can appear in distinct drafts. Prior drafts stay available for manual review.

## Automatic retries

The generator defaults to five extra attempts per request. Choose Off or 1 to 10 before starting. The queue shows the maximum possible request count. Each attempt can incur a charge. Empty or incomplete JSON, invalid draft text, rate limits and transient provider errors can retry before any draft has been written. Retries keep the selected model, product, language, batch and source fingerprint. A new reference is required on every reply.

When a group fails draft validation, its next eligible retry requests one draft at a time. Every draft carries forward the attempts already used by its group. The displayed maximum accounts for these individual requests. Each note must integrate a short, verified phrase from the description. Drafts with placeholders or repeated phrases are rejected.

For an HTTP 400 that points to optional settings, or a generic OpenRouter 400 error object, the queue can use one of the selected retries to simplify the request. It keeps the model, messages and output limit and omits the optional reasoning, temperature and JSON schema parameters for the rest of the queue. The same product, evidence and draft checks apply. A second 400 on a simplified request stops the run. With retries off, the queue waits for manual confirmation before sending another request.

The delay starts at 3 seconds and doubles to a maximum of 60 seconds. A longer provider delay takes precedence. Stop cancels a pending retry. When the limit is reached, the queue pauses so you can resume unfinished drafts one at a time. Billing, permission, product identity, provider refusal and ambiguous transport or storage errors stop the run.

## Output limits and recovery

The output limit includes the draft text, JSON and any reasoning tokens counted by the provider. Automatic mode requests 8,192 tokens for recognized reasoning models. Other models retain the previous limit of 1,200 plus 720 per draft. Choose a different limit before starting or resuming if necessary. A known lower provider limit takes precedence. A higher limit may increase costs. Fetch models to refresh provider capabilities. The generator requests a reduced reasoning budget or low effort only when advertised. Nemotron 3 Ultra uses the provider's reasoning defaults.

A length cutoff pauses the queue before saving the affected group. Keep the tab open. The Resume button requests only unfinished drafts, one at a time, with the original product selection and model. A new request may incur charges. Resuming requires confirmation. A reload or closing the page clears the paused queue. After a reload check Synthetic Drafts and request only what is missing. Ambiguous network failures cannot be replayed automatically.

## Diagnostics
The live panel shows the selected model, request count, provider-reported tokens and server timing. Buffered hosts may deliver several stages together. Reply diagnostics show JSON parse errors, finish reasons and reply size when available. Pending drafts include the failed group. The failure counter tracks requests separately.

- **400** means OpenRouter rejected the request. The log identifies recognized settings, model, access or length errors without displaying private provider replies. If the reason is unclear, check OpenRouter Activity for the request time and model.
- **429** means rate limited. Follow the displayed wait if the provider supplies one.
- **403 or 404** can mean the chosen model or endpoint is unavailable to this key. Check account policies before selecting another ID.
- **Invalid JSON, truncated output or a short group** means the response could not be verified. Try one short draft per request.
- **Evidence mismatch** means a supporting phrase could not be verified. Check the source description. Never publish a claim solely because it passed an automated check.

## Publication
Select new synthetic drafts and choose Approve and show in Reviews. Only clearly labeled text appears after the customer reviews on page one of the standard product Reviews tab. No sample names, dates or star ratings appear there. The native review table, counts and structured ratings remain unchanged. The output language must match the storefront language and the source product must still match. All stores sharing that product and translation can display it. Hide from Reviews reverses approval. Editing or rejecting a draft hides it. Legacy drafts without a source fingerprint cannot be published. Custom themes bypassing the standard review endpoint require integration.

The editorial CSV includes `product_id`, the fictional `author` alias, `text`, the draft `rating`, the sample `date` and `editorial_draft_id`. For genuine feedback, use `product_id` and `text`. You can reuse the editorial export layout for replacement text. Include `author`, `rating` and `date` or `date_added` when available. The workspace displays a missing name as Anonymous and holds unrated feedback pending until its original customer rating is entered. The importer checks for editorial content before writing customer reviews. Keep API credentials and database backups private.
