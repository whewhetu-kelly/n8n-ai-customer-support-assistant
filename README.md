# AI-Powered Customer Support Assistant

An n8n automation that answers customer questions from a business knowledge base, keeps the conversation history, and hands the chat to a person through Telegram when needed. It uses free tools only and runs on a local n8n install.

## The problem

Businesses answer the same questions about prices, delivery, warranties and bookings all day. This project answers those automatically, so the team only handles the chats that need a person.

## What you get

A web chat for customers, a Telegram alert when someone needs the team, and a staff page to reply from.

## Features

- Answers from a knowledge base kept in Google Sheets, refreshed every minute.
- Classifies each enquiry and uses recent chat history to understand follow-up questions.
- Escalates complaints and requests for a person, without repeating alerts for the same chat within the cooldown period.
- Shows staff replies in the customer's chat.
- Hides email addresses and phone numbers before messages reach the AI or are stored.
- Sends a daily analytics report and a Telegram alert when a workflow fails.
- Serves two demo businesses: StyleHub (e-commerce) and Grandview Hotel.

## How it works, step by step

### 1. A customer asks about delivery

The customer types a question in the web chat. The assistant classifies it, searches the business's knowledge base and writes a reply from the matching entries. The answer comes from the business's own information, not from general AI knowledge.

<img src="images/01_grounded_delivery_answer.png" alt="Chat showing a delivery answer" width="100%">

### 2. The same question in different words

Customers do not use the exact words in a policy document. Before searching, the AI rewrites the message into a clear standalone question and picks search words, so a differently worded warranty question can still find the right entry.

<img src="images/02_word_variation_warranty_answer.png" alt="Warranty question answered despite different wording" width="100%">

### 3. The chat is escalated with a reference

When a customer asks for a person, complains or needs something only staff can do, the assistant hands the chat over and gives the customer a reference number. Repeat messages within 30 minutes (the default) do not open another escalation.

<img src="images/03_escalation_with_reference.png" alt="Escalation message with a reference number in the chat" width="100%">

### 4. The team gets a Telegram alert

The alert carries the reference, business, reason, category, customer message, recent chat and a link that opens this conversation on the staff reply page. The team does not have to search for the chat.

<img src="images/04_telegram_alert_reply_link.png" alt="Telegram alert with a reply link" width="100%">

### 5. A staff member replies

The link opens the staff reply page. The reply is sent to the Human Replies workflow, which saves it to the chat history and logs it in the Google Sheet.

<img src="images/05_staff_reply_page.png" alt="Staff reply page" width="100%">

### 6. The customer sees the reply

The reply appears in the same chat, marked as coming from the Support team, so the customer never has to switch channels. For 10 minutes after a staff reply, the customer's next messages go to that person.

<img src="images/06_customer_sees_support_team.png" alt="Customer chat showing a Support team message" width="100%">

### 7. Two businesses, kept separate

One set of workflows serves both StyleHub and Grandview Hotel. Each message carries a business ID, and each business has its own knowledge entries and settings, so one business's answers are not used for the other.

<img src="images/07_two_businesses_isolation.png" alt="Second business chat using its own knowledge" width="100%">

## Behind the scenes

### Knowledge base

The business edits its answers in an ordinary Google Sheet, with no code. A sync workflow copies the changes into n8n every minute.

<img src="images/08_knowledge_base_sheet.png" alt="Knowledge base in Google Sheets" width="100%">

### Workflow canvas

The automation as built in n8n. The main pipeline validates the message, loads settings and history, classifies the enquiry, searches the knowledge base, answers or escalates, and logs the result.

<img src="images/09_workflow_canvas.png" alt="The workflow in the n8n editor" width="100%">

### Analytics report

Every day at 8pm a report records total enquiries, automatic answers, escalations, unanswered questions, top categories and most used knowledge entries. A short summary is also sent to Telegram. It shows the business what to add to its knowledge base.

<img src="images/10_analytics_report.png" alt="Analytics tab in Google Sheets" width="100%">

## Architecture

```mermaid
flowchart TD
    A[Customer chat] --> B[Support Pipeline]
    S[(Google Sheets)] --> Y[Sync to data tables]
    Y --> B
    B --> C[Answer the customer]
    B --> D[Telegram escalation]
    D --> E[Staff reply page]
    E --> F[Human Replies]
    F --> A
    B --> S
    F --> S
```

| Workflow | Purpose | Runs |
|---|---|---|
| CS - Support Pipeline v3 | Answers, classifies, logs and escalates | On each message |
| CS - Human Replies | Saves staff replies and returns them to the chat | On each request |
| CS - Sync Sheet to Tables | Copies settings and knowledge base into n8n | Every minute |
| CS - Analytics Report | Saves and sends support figures | Daily, 8pm |
| CS - Cleanup Old Chats | Removes table rows older than 30 days | Daily, 3am |
| CS - Error Handler | Sends a Telegram alert on failure | On failure |
| CS - Crash Test | Fails on purpose to check the alert | Manual call |

## Repository layout

```
├── README.md
├── images/       screenshots used in this README
├── web/          customer chat and staff reply page (PHP)
└── workflows/    the 7 n8n workflow exports
```

## Data structure

One Google Sheet holds the settings, knowledge base and records.

| Tab | Columns |
|---|---|
| Config | scope, key, value |
| KnowledgeBase | kb_id, business_id, category, title, content, keywords, active, last_updated |
| Messages | timestamp, conversation_id, customer_id, business_id, role, message, category, kb_ids, confidence, escalated, status, reference, latency_ms, timing |
| Escalations | escalation_id, status and escalation details |
| Analytics | report_date, period, total_enquiries, answered_automatically, escalated, unanswered, errors, automation_rate, top_categories, top_kb_entries, unanswered_examples |

## Tech stack

- n8n (self-hosted, local)
- JavaScript in Code nodes
- Groq and Gemini APIs
- Google Sheets and n8n data tables
- PHP staff reply page
- Telegram Bot API

## Setup

1. Create a Google Sheet with the five tabs above.
2. Import each file in `workflows` into n8n.
3. Add credentials for Google Sheets, Telegram, Groq, Gemini and the chat secret (Header Auth), then select them in the nodes.
4. Replace `YOUR_GOOGLE_SHEET_ID` and `YOUR_TELEGRAM_CHAT_ID`.
5. Run Sync Sheet to Tables once, then publish the workflows.
6. Set Error Handler as the Error Workflow of the other workflows.
7. Copy the `web` folder into your XAMPP `htdocs`, copy `config.example.php` to `config.php`, then set your chat secret and a staff password.
8. Open `chat.html` to chat as a customer and `agent.php` to reply as staff.

## Credits

Built by Kelly (codebykelly).
