# Set up WhatsApp

One business number serves all companies. A person is known by the mobile number they sign in with.

## 1. On Meta's side

1. Verify the business in Meta Business Settings. This can take days, so start early.
2. Make an app of the type "Business" and add WhatsApp.
3. Add a phone number that is not used in the WhatsApp app on a phone.
4. Make a system user with a token that does not expire, with `whatsapp_business_messaging` and `whatsapp_business_management`.
5. Send the message templates below for approval.

## 2. On our server

Never in this repo and never in a chat.

| Setting | Where it comes from |
|---|---|
| `WHATSAPP_TOKEN` | The system user token |
| `WHATSAPP_PHONE_ID` | The ID of the phone number, not the number |
| `WHATSAPP_APP_SECRET` | App settings, Basic |
| `WHATSAPP_VERIFY_TOKEN` | Any long random word |
| `WHATSAPP_NUMBER` | The number as people should see it |

## 3. Connect them

In the app, open WhatsApp, Configuration. Address: `https://OUR-ADDRESS/hooks/whatsapp`. Verify token: the word from above. Subscribe to `messages`.

## Message templates

Language English. Category "utility", except the sign-in code.

| Name | Text | Buttons |
|---|---|---|
| `sign_in_code` | Category "authentication", with a copy button | Copy code |
| `approval` | `{{1}}` new line `{{2}}` new line `Open: {{3}}` new line `You can also answer here.` | Quick replies: Approve, Do not approve, Ask a question |
| `question` | `{{1}}` new line `{{2}}` new line `Open: {{3}}` new line `You can also answer here.` | Quick reply: Answer |
| `update` | `Update for you:` `{{1}}` new line `{{2}}` new line `Open: {{3}}` new line `Thank you.` | None |
| `invite` | `You are invited:` `{{1}}` new line `{{2}}` new line `Open: {{3}}` new line `It works for 7 days.` | None |

Meta may ask for small changes in the words. The order of the parts must stay.

## What it does

- Answers only a registered number. Others get one message a day that says how to join.
- A photo or PDF becomes a bill. A line such as "350 to Raju for auto" becomes a payment.
- Asks for one missing thing at a time. "Wrong" undoes the last one.
- Uses the same rules as the website for who may see and do what.
- Answers are free text, which Meta allows for 24 hours after a person writes. Messages we start use the templates.
