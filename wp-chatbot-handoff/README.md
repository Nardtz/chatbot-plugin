# WordPress Chatbot Handoff Plugin

## Vision
Deliver an OpenAI-powered support chatbot for WordPress that hands off to humans inside the WP admin and stays in sync with future web/mobile companions.

## Major Components
- **Core plugin (PHP):** Registers assets, REST endpoints, and database tables for conversation storage.
- **Chat widget (JS):** Embeddable frontend widget that posts to your managed gateway (desktop = text chat, mobile = voice CTA).
- **Admin console (React-lite):** WP dashboard page for staff to monitor conversations, respond manually, and resolve tickets.
- **Integration service hooks:** Abstractions for OpenAI fulfillment today, notification dispatch, and real-time updates (Supabase/Firebase ready) tomorrow.

## Data Flow Overview
1. Visitor sends a message through the widget → REST `POST /conversations/{id}/messages`.
2. Plugin relays the message history to your hosted gateway, which in turn calls OpenAI and returns a reply.
3. When the assistant determines a handoff is required (future hook), the conversation is flagged for a human.
4. Admin console and external apps receive event via notifications; an agent can claim the conversation.
5. Agent replies through admin UI → REST `POST /conversations/{id}/human-reply` → visitor receives message in real time.

## Key WordPress Features to Implement First
- Activation hook to create `wp_chatbot_conversations` and `wp_chatbot_messages` tables.
- Settings page for gateway endpoint & license token plus mobile voice CTA options.
- REST routes for session creation, messaging, human claim/release.
- Admin live console with conversation list, transcript view, and human reply composer.
- Frontend widget enqueue + shortcode or block registration.

## Future Integration Hooks
- Webhook endpoint for external fulfillment events or async processing.
- Supabase/Firebase notifier class for push + presence updates.
- Web/mobile apps consume the REST API and subscribe to notifications.


## Next Steps
- Add Supabase real-time sync + persistent auth for visitor/agent clients.
- Introduce explicit human-handoff triggers (function calling) on the gateway and agent claim workflows.
- Replace vanilla widgets with componentized React/Vue apps once requirements solidify.
- Harden authentication for REST routes (visitor tokens, agent capabilities).
- Create Gutenberg block/shortcode to embed the chatbot widget and hydrate it with live conversation state.
