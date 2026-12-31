# Chris & Andrés — Personal Site & Vegan Life Together

Source and operating guide for [chrisandandres.com](https://chrisandandres.com/) and [veganlifetogether.com](https://veganlifetogether.com/), a static website with Supabase-backed meal planning and newsletter features.

## How the site is built

The public site uses plain HTML, CSS, and browser JavaScript. There is no frontend framework, package manager, bundler, or build step. The pages are served from the existing cPanel account; Supabase stores the application data and n8n runs the AI, image, and newsletter automations.

### Main files

| Path | Purpose |
| --- | --- |
| `index.html` | Personal landing page with two journey choices, personal story, and videos |
| `plant-based.html` | Vegan Life Together: recipes, weekly menu, grocery list, newsletter signup, SEO metadata, and structured data |
| `meal-planner.html` | Private owner workspace for drafting, editing, approving, illustrating, and publishing meal plans |
| `newsletter-admin.html` | Private newsletter studio for subscriber management and campaigns |
| `unsubscribe.html` | Subscriber unsubscribe landing page |
| `assets/images/` | Site photography and visual assets |
| `*.jpg`, `IMG_2807.JPG` | Root-level recipe and hero images used by the homepage |
| `favicon.svg`, `site.webmanifest` | Site icon and install metadata |
| `robots.txt`, `sitemap.xml`, `llms.txt` | Search crawler, sitemap, and AI discovery files |
| `.cpanel.yml` | cPanel deployment instructions |

The two private admin pages include `noindex,nofollow` metadata. They still enforce owner authentication in the application; the metadata is not an access-control mechanism.

## Website identity and navigation

The personal site is `https://chrisandandres.com/`. Vegan Life Together is `https://veganlifetogether.com/`. The vegan source remains in `plant-based.html` and is deployed as the new domain's `index.html`. Both sites share the existing GitHub repo, cPanel account, Supabase and n8n. Old public vegan routes redirect to their corresponding new-domain locations with query and fragment intact. Private owner workspaces and legacy unsubscribe links remain on the existing domain to preserve authentication, email delivery and all saved data. Newsletter signup uses the same workflow with both origins allowed. No new admin account or auth redirect required. The existing original video is hosted on the personal site's asset URL and should be rerecorded with the new brand when ready.

## Meal planning and publishing

### Draft-to-site flow

1. The owner signs into `meal-planner.html` using a one-time email code from Supabase Auth. The workspace accepts `chris@chrisandandres.com`.
2. The planner sends the requested week, notes, and the signed-in access token to the active n8n AI Meal Planner workflow. The workflow verifies the owner session and returns a seven-day plan as a draft; it does not publish automatically.
3. Saving and status changes go through the Supabase Edge Function `chrisandandres-meal-planner`. Its authenticated API supports:
   - `GET` — list saved plans.
   - `POST { action: "save_draft", week_start, plan, notes }` — save a new version as a draft.
   - `POST { action: "approve", id }` — approve a saved plan.
   - `POST { action: "publish", id }` — publish an approved plan after every meal has an image.
4. After approval, “Generate meal photos” sends a request for each meal without an image, in sequence. The photo workflow verifies the owner and plan status, builds an image prompt from the meal, generates the image, saves it to Supabase Storage, and writes the public image URL back to the meal. The current image model is `gpt-image-2`.
5. Publishing updates the saved plan status. The Vegan Life Together homepage calls the Supabase RPC `get_chrisandandres_current_meal_plan()`, which returns the most recently published plan by `published_at`. The Vegan Life Together page uses its `week_start` and meal image URLs to display the week, recipes, and photos.

**Operational note:** the planner’s photo button queues all missing photos for the selected plan; it does not offer a per-meal photo retry. Publishing is disabled until all meals have images. A newly published plan replaces the previous one on the public homepage according to publication time.

### Meal-plan data

The `chrisandandres_meal_plans` table stores one row per saved version. Important columns include `week_start`, `status`, `version`, `plan` (JSONB), `generation_notes`, timestamps, `approved_at`, and `published_at`. The JSON plan holds the seven days, meals, ingredients, instructions, grocery list, and generated image URLs.

Direct anonymous and authenticated API access to this table is blocked by row-level security. The owner-only Edge Function uses a server-side service key after verifying the Supabase Auth token and owner email. The public site reads only through the narrowly scoped current-plan RPC.

Generated files are stored in the public Supabase Storage bucket `dp-public-assets`, beneath:

```text
chris-and-andres/meal-plans/<plan-id>/day-<day-index>-meal-<meal-index>.png
```

The database stores the corresponding public URL on the meal as `image_url`.

## Newsletter

- The public forms in `plant-based.html` and `index.html` submit directly to the Supabase Edge Function `chrisandandres-newsletter`. It uses the existing subscriber RPC to record opt-in, language and consent in `chrisandandres_subscribers`, independently of n8n. The source is `supabase/functions/chrisandandres-newsletter/index.ts`.
- `newsletter-admin.html` uses Supabase Auth and owner-restricted data policies. Campaign records live in `chrisandandres_newsletter_campaigns`.
- The owner-authenticated n8n `chrisandandres-newsletter-send` workflow sends campaigns through the configured Resend credential to subscribed recipients. The newsletter studio shows the audience count and asks for confirmation before a send.
- `unsubscribe.html` calls the same Edge Function with the subscriber-specific token and marks the subscriber unsubscribed. No subscriber data or service-role credentials are exposed in the browser. Both owned domains (including www) are allowed; the function is intentionally public for opt-in and validates unsubscribe tokens. Sending workflows must target subscribed records only.

Subscriber and campaign data are separate from the meal-plan records. Newsletter signup is opt-in; do not import or send to people who have not subscribed.

## Integrations and configuration

| Service | What it does |
| --- | --- |
| Supabase project `wvhnfnmndtnkjrhxfqbf` | Auth, Postgres tables, Edge Function, RPC, and public meal-photo storage |
| n8n | AI meal generation, meal-photo generation, and newsletter campaign sending |
| OpenAI credential in n8n | Generates recipe-specific meal photos |
| Resend credential in n8n | Sends newsletter campaigns |
| cPanel Git Version Control | Pulls the GitHub repository and runs `.cpanel.yml` to deploy site files |

Active production webhook paths used by the site:

- `/webhook/chrisandandres-meal-plan-ai`
- `/webhook/chrisandandres-meal-image`
- `/webhook/chrisandandres-newsletter-send`

Public newsletter signup and unsubscribe endpoint (not n8n): `https://wvhnfnmndtnkjrhxfqbf.supabase.co/functions/v1/chrisandandres-newsletter`.

The site contains a Supabase **publishable** client key so browser code can use Supabase Auth and the public RPC. Publishable keys are designed for client use and do not replace database policies. Service-role keys, Resend credentials, and other private secrets belong only in Supabase Edge Function secrets or n8n credentials/variables. **Never commit private keys, access tokens, or credentials to this repository.**

### Important owner and URL settings

- Owner email is checked in the meal planner page and again by the server-side Edge Function and n8n owner-verified workflows. If the owner email changes, update and verify each check consistently.
- CORS for the public newsletter intake allows both owned domains. The existing Supabase Auth redirect allowlist and admin workflow origins remain on chrisandandres.com.
- Do not point this project at another site’s Supabase project or subscriber table. The meal plan and newsletter tables are specifically named for Chris & Andrés.

## Local preview

Because the frontend is static, a basic preview can be served from the repository root:

```bash
python3 -m http.server 8000
```

Then open `http://localhost:8000`. The public HTML and local assets can be inspected this way. Live Supabase and n8n features still depend on their configured CORS/auth settings and should be verified on the production origin.

There is no `npm install` or frontend build command.

## Deploying to chrisandandres.com

The GitHub default branch is `main`. A GitHub commit alone does **not** run the cPanel deployment.

1. Commit and push reviewed website changes to `main`.
2. In cPanel, open **Git™ Version Control** and the repository at `/home/soluykqf/repositories/chrisandandres`.
3. Choose **Update from Remote** to pull the current `main` branch.
4. Confirm the HEAD commit is the intended commit.
5. Choose **Deploy HEAD Commit**. The active `.cpanel.yml` runs `deploy-vegan-home.sh` to safely back up and publish `plant-based.html` as the Vegan Life Together homepage (`/home/soluykqf/veganlifetogether.com/index.html`), then runs the existing `deploy-personal.sh` for the Chris & Andrés personal site. Other vegan-site files are not changed by the homepage-only task; use the appropriate reviewed deployment for changes outside that scope.
6. Open the live page with a fresh reload and verify the changed content and any relevant dynamic feature.

The deployment script copies files into the domain document root; it does not deploy Supabase schema/functions or n8n workflows. Those backend components are managed in their respective services.

## Backend change management

This repository contains the browser-side source and cPanel deployment script. The public newsletter Edge Function source is included here for maintenance. Other Supabase Edge Functions/schema policies and n8n workflows are managed in their respective services; this is not a complete infrastructure project. When changing backend behavior, document and deploy that backend change in its service as well as updating any affected site code. Keep secrets out of GitHub.

## Troubleshooting

- **Planner login does not arrive:** confirm Supabase email OTP delivery and the Auth redirect URL for `meal-planner.html`.
- **AI generation fails:** check the active n8n meal-planner execution, the configured AI credential, and its owner-token verification.
- **Photo generation fails:** check the n8n photo execution, supported image model, storage upload, and plan status. The plan must be approved before photo generation.
- **The homepage shows the previous menu:** confirm the intended plan status is `published`, that `published_at` was updated, and that the public RPC returns that plan. Reload the homepage after the RPC response.
- **A website edit is missing:** confirm the cPanel repository was updated from remote and the intended HEAD commit was deployed.
- **Newsletter count or sends look wrong:** check the dedicated subscriber table, confirm only `subscribed` rows are included, and inspect the n8n execution. Do not send a campaign until the audience and confirmation screen are correct.

## Privacy and food notes

Meal plans and subscriber records are separate datasets. Owner-only pages are not public admin APIs; server-side operations verify the owner. AI-generated recipe suggestions and images should be reviewed before publication. Besties references are inspiration and do not verify inventory or current prices; check product labels to confirm packaged items are vegan.

## Shop Our Favorites

The curated shopping page is `/shop/`; the owner console is `/shop/admin.html` (noindex). Both are plain HTML/CSS/JavaScript and use the existing Supabase project `wvhnfnmndtnkjrhxfqbf`; product edits publish directly from Supabase without a GitHub deployment. The Vegan Life Together homepage shows up to four featured products and links to the shop.

### Tables and permissions

- `chrisandandres_shop_categories`: seven starter categories and category display order/active status.
- `chrisandandres_shop_products`: names, descriptions, retailer URLs, images, optional price, featured/sponsored/vegan flags, and optional Chris/Andrés pick notes. The catalog starts empty; no products, prices, claims or affiliate IDs are seeded.
- `chrisandandres_shop_clicks`: timestamped outbound clicks with product/category/retailer. This is click analytics only and does not represent purchase or commission data.
- Supabase Storage bucket `chrisandandres-shop`: public product photos; authenticated upload/update/delete is restricted by RLS to `chris@chrisandandres.com`.

A one-time email code authenticates the shop admin. Table RLS permits public reads only for active categories and published products; mutations and analytics reads are owner-only. Public clients can record a click only for a published product. All product links are stored as full HTTPS URLs, so affiliate parameters from different programs are preserved. Do not invent affiliate IDs. Add Amazon’s required disclosure before publishing any Amazon links. Product prices are optional; use them only when current and allowed by the retailer.

### Adding and publishing products

1. Open `https://chrisandandres.com/shop/admin.html` and sign in as the site owner.
2. Use Products to enter the retailer’s product URL, brand, description, retailer, category and descriptive image alt text. Upload a licensed/authorized image or use an authorized image URL.
3. Add a personal note only after Chris or Andrés approves it. Select Vegan verified only after checking the product and its current packaging. Mark sponsored items clearly.
4. Save as a draft to preview, then publish when the listing is approved. Product changes appear on the live site immediately. Category changes are managed from Categories; outbound stats are in Click analytics and can be filtered by date.

### Affiliate policy

The system accepts links from Amazon Associates, individual brands, retailers, travel partners and local businesses; it does not implement checkout. The buyer leaves for the retailer to purchase. Prices remain blank by default. Do not call click totals sales, commissions or revenue unless transaction reports verify them.

### Migration

The schema and RLS setup are recorded in `supabase/migrations/20261211_create_chrisandandres_shop.sql`. It was applied to the existing project without touching the unrelated `fit_*` commerce tables.


## Burger of the Week publishing

The homepage reads its featured burger from `public.chrisandandres_burgers`. The current feature is The Pacific Gold Double; its published promotional card is separate from its recipe publication state. This lets the homepage feature use approved artwork and description while ingredient quantities and preparation instructions remain unpublished until completed.

Open `/burger-admin.html` after signing in with the site owner email (also linked from the private meal planner). The owner can upload the promotional artwork and standalone food photo, set a week, edit the description, add confirmed ingredients and preparation steps, add sauce details and related product URLs, publish a complete recipe, feature a published burger, or archive a previous one. Recipe publication is blocked unless ingredient quantities, units, and instructions are present. Public rows are limited by RLS to published and archived records; draft access and writes are owner-only. Artwork uploads use the existing public `dp-public-assets` bucket under `chris-and-andres/burgers/` with owner-scoped write policies.

The homepage now uses the actual published meal plan, removes duplicated menu promos, and places the day selector and grocery list behind an expandable detail view. It does not invent sample weekly menus. The Spanish toggle translates the redesigned editorial sections; user-authored meal and recipe titles continue to display as published.
