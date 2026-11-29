# WhatsApp receipts

Checkout automatically sends a PDF receipt only when the sale is linked to a regular customer who has a saved phone number and has agreed to receive WhatsApp receipts. The WhatsApp send happens after the sale commits; a send failure does not roll back the sale.

## Meta setup

1. Create or select a Meta app connected to the business's WhatsApp Business Account and sender phone number.
2. Create and get approval for a **Utility** message template with a **document header** and this body text (or an equivalent body with the same two variables):

   `Your PT Frozen Foods receipt {{1}} for {{2}} is attached.`

3. Put the permanent access token, phone number ID, exact approved template name, and language code in the deployment environment:

   ```dotenv
   WHATSAPP_ACCESS_TOKEN=
   WHATSAPP_PHONE_NUMBER_ID=
   WHATSAPP_GRAPH_API_VERSION=v26.0
   WHATSAPP_RECEIPT_TEMPLATE=
   WHATSAPP_REMINDER_TEMPLATE=
   WHATSAPP_TEMPLATE_LANGUAGE=en
   WHATSAPP_DEFAULT_COUNTRY_CODE=91
   ```

   Keep the access token secret. The default country code is used only for saved 10-digit numbers; numbers already containing a country code are preserved.

4. Run `php artisan migrate` to add customer consent and sale send status. For existing customers, an owner must record consent from the customer's Edit page before receipts will be sent.

Messages are submitted to Meta synchronously during checkout with a short timeout. A successful API response means Meta accepted the message; delivery confirmation is separate. Checkout reports and records `sent`, `failed`, `skipped`, or `not_configured` while keeping the completed sale intact.

For balance reminders, create a separate approved Utility template with a text body containing two variables, for example: `Hello {{1}}, your outstanding balance with PT Frozen Foods is {{2}}. Please contact us to arrange payment.` Set its name as `WHATSAPP_REMINDER_TEMPLATE` and use the same configured language. Run migrations and record separate reminder consent on the customer edit page. Owners and managers can send a reminder from a customer account; the amount is calculated from current credit sales less recorded repayments.
