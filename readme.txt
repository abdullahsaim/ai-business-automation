=== AI Business Automation for WordPress ===
Contributors: aibawp
Tags: ai, automation, seo, chatbot, woocommerce, content generation, marketing, analytics
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered business co-pilot for WordPress: content generation, SEO automation, RAG chatbot, WooCommerce AI, workflow automation & analytics.

== Description ==

**AI Business Automation for WordPress** is the category-defining plugin that puts an AI co-pilot inside your WordPress dashboard.

= 🚀 Core Features =

**AI Content Creation Engine**
* Generate SEO-optimized blog posts, product descriptions, and landing page copy
* Rewrite and improve existing content with your brand voice
* AI-powered internal link suggestions using semantic similarity
* DALL-E 3 featured image generation saved directly to your media library
* Bulk content generation for agencies

**AI SEO Automation**
* Real-time on-page SEO scoring (0–100) with actionable recommendations
* AI keyword suggestions with search intent classification
* Meta title and description generator with character count preview
* Schema markup generation (Article, Product, FAQ, HowTo, LocalBusiness)
* Compatible with Yoast SEO and RankMath

**AI Customer Support Chatbot**
* RAG (Retrieval Augmented Generation) powered chatbot trained on your site content
* Automatically learns from your posts, pages, and WooCommerce products
* Lead capture forms integrated into conversations
* Conversation inbox with escalation to human agents
* WhatsApp Business API integration

**WooCommerce AI Automation**
* Bulk AI product description generator
* AI review response generation (draft or auto-post)
* AI upsell/cross-sell recommendations using collaborative filtering
* Smart pricing suggestions with confidence scores
* Abandoned cart recovery with AI-personalised email sequences

**Visual Automation Workflow Builder**
* Drag-and-drop node-based workflow builder (like Zapier, inside WordPress)
* 12+ built-in triggers including post published, order created, abandoned cart
* 10+ built-in actions: send email, post to social media, generate AI content, webhooks
* Real-time execution logs with per-step status

**Marketing Automation**
* Social media auto-posting to Facebook, Instagram, LinkedIn, Twitter/X
* AI caption and hashtag generation per platform
* Email campaign generation with AI subject lines
* Ad copy generator for Google Ads, Meta Ads, LinkedIn Ads
* Lead scoring with RFM segmentation

**Analytics & AI Insights**
* AI-generated weekly business performance summaries
* Sales forecasting with confidence ranges
* Content performance scoring
* Anomaly detection for traffic and conversion changes

= 🤖 AI Providers Supported =

* **OpenAI** (GPT-4o, GPT-4o-mini, DALL-E 3)
* **Anthropic** (Claude 3.5 Sonnet, Claude 3 Opus)
* **Local LLM** (Ollama, LM Studio, any OpenAI-compatible endpoint)

= 🔌 Plugin Integrations =

WooCommerce, Yoast SEO, RankMath SEO, Elementor, Contact Form 7, WPForms

= 🆓 Free vs Pro =

The free version includes basic content generation (5/month), basic SEO analysis, and limited automation workflows (3 active).

**Pro** unlocks unlimited content generation, the AI chatbot with RAG, all WooCommerce AI features, unlimited workflows, marketing automation, and AI analytics insights.

[Get Pro at aibawp.com](https://aibawp.com/pricing)

== Installation ==

1. Upload the plugin ZIP file via Plugins → Add New → Upload Plugin
2. Click Activate Plugin
3. Navigate to AI Automation → Settings
4. Enter your OpenAI API key (or Anthropic/Local LLM)
5. Click Test to verify your key, then Save Settings
6. Optional: Enter your AIBAWP license key to activate Pro features

== Frequently Asked Questions ==

= Which AI provider should I use? =

OpenAI (GPT-4o-mini) is the recommended starting point — best balance of quality, speed, and cost. Switch to Anthropic Claude for longer-form content that requires more nuanced reasoning. Use Local LLM for complete data privacy with no data leaving your server.

= Does this replace Yoast SEO or RankMath? =

No. AIBAWP works alongside your existing SEO plugin, adding AI-generated metadata and scoring on top of it.

= Is my content sent to OpenAI? =

When you use OpenAI as your provider, yes — content is sent to OpenAI's API for processing, subject to their privacy policy. Use the Local LLM provider (Ollama) to keep all data on your server.

= How does the chatbot work? =

The chatbot uses RAG (Retrieval Augmented Generation): your site content is chunked, embedded as vectors, and stored locally. When a visitor asks a question, relevant chunks are retrieved and sent to the AI to generate an accurate, grounded response.

= Does it work with WordPress Multisite? =

Yes — full multisite support with both network activation and per-site activation modes.

= What happens when I run out of credits? =

AI features are paused until credits are replenished. You can top up credits any time from the Settings page without downtime.

== Screenshots ==

1. Main dashboard with KPI overview and AI insights
2. Content AI generator – create blog posts in seconds
3. SEO analyzer with 4-factor scoring breakdown
4. AI chatbot conversation inbox
5. Visual automation workflow builder
6. WooCommerce AI product enhancer
7. Analytics dashboard with sales forecast
8. Settings – AI provider configuration

== Changelog ==

= 1.0.0 =
* Initial release
* Content AI module: blog generator, rewriter, image generation, internal linker
* SEO module: on-page analyzer, meta generator, schema builder, keyword engine
* AI Chatbot module: RAG knowledge base, conversation manager, lead capture
* WooCommerce AI module: product enhancer, review responder, upsell engine, cart recovery
* Automation module: workflow engine with 12+ triggers and 10+ actions
* Marketing module: social scheduler (4 platforms), email campaigns, lead scorer
* Analytics module: insights engine, sales forecasting, content performance
* REST API: 40+ endpoints across 8 controllers
* React SPA admin dashboard
* Gutenberg editor sidebar integration
* Full WordPress Multisite support
* AES-256-GCM API key encryption
* Support for OpenAI, Anthropic, and Local LLM providers

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade path needed.
