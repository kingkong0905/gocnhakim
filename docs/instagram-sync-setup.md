# Set up the Instagram sync

Each Instagram post becomes a WooCommerce product. The product name comes from the first line of the
caption, the description from the caption, the hashtags become product tags, and the price comes from
the caption. Photos are copied into the WordPress media library, because Instagram's image links expire.

The plugin can read posts in two ways. Set **Where posts come from** on the sync page:

- **Apify scraper (default).** No Meta app and no Instagram token. Needs an Apify account and an API
  token. Apify bills each returned post.
- **Official Instagram API.** Needs a Meta app, an Instagram token, and a professional account. Kept as
  an option. Part 2 below covers it.

## Part 1: Apify scraper (default)

1. **Create an Apify account** at https://apify.com and sign in.
2. **Copy the API token.** In Apify, open **Settings > API & Integrations** and copy the personal API
   token.
3. **Check the price.** The plugin runs [apify/instagram-post-scraper](https://apify.com/apify/instagram-post-scraper).
   Its price per post is on the actor page. The plugin was built against $0.0023 per post, and the free
   tier is a little higher. Check the current price there before you budget.
4. **Enter the settings.** In WordPress, go to **WooCommerce > Instagram Sync**:
   - **Where posts come from:** Apify scraper.
   - **Apify API token:** paste the token and save.
   - **Instagram username to read:** the account name, for example `kim.officialforwork`. The account
     must be public.
   - **Posts per sync:** 50 by default. Each run reads these posts again, so a smaller number costs less.
5. **Test and run.** Click **Test connection**. The page should show the Apify account name and the
   username to read. Then click **Sync now**.
6. **Schedule.** The default is every hour. Each run reads the posts again, so hourly costs about 24 times as much as daily. With 50 posts per run, that is about 1,200 posts a day, or roughly $2.80 a day at $0.0023 per post. Lower **Posts per sync** or switch to daily to reduce the cost. The profile photo and follower count are read once a day, whatever this setting is.

**Terms and risk.** Apify reads posts by scraping Instagram's public pages. Instagram's terms restrict
scraping, so the scraper can be blocked, and the data can stop coming when Instagram changes its pages.
The sync then shows an error and changes nothing.

**Removals.** A product is drafted when its post is no longer in the list. This happens only when the list
is shorter than the **Posts per sync** limit. If the account has more posts than the limit, removals are
skipped, and the sync message says so. Raise the limit to cover all posts.

## Part 2: Official Instagram API (optional)

Use this only if you want the official API instead of Apify. It needs a Meta app, a professional
Instagram account, and a token.

1. **Use a professional account.** The Instagram account must be a Business or Creator account.
2. **Create a Meta app.** Go to https://developers.facebook.com/apps and create an app. Choose a use case
   that includes Instagram.
3. **Set up the Instagram login.** In the app dashboard, open **Use cases > Manage messaging & content on
   Instagram > Customize**, and choose **API setup with Unified login** (marked as recommended). Do not use
   **API setup with Facebook login**: it needs a Facebook Page connected to the account, and this plugin
   does not call that path. Add the Instagram account and allow the `instagram_business_basic` permission.
   If the account is not your own Meta login, add it under **App roles** first.
4. **Generate a token.** Click **Generate token** next to the account, log in to Instagram if asked, and copy
   the token. A token generated in the dashboard lasts 60 days.
5. **App secret (only if needed).** Leave it empty for a dashboard token. Only a short-lived token (about 1
   hour) needs it. The Instagram app secret is under **Instagram > API setup with Instagram login > Business
   login settings**. If it isn't there, try **App settings > Basic**.
6. **Enter the settings.** In **WooCommerce > Instagram Sync**, set **Where posts come from** to the official
   API, paste the token, leave **App secret** empty for a dashboard token, and click **Save settings**. Then
   click **Test connection**. It should show **Connected to Instagram as @your_account**.

The token is renewed automatically 30 days after it was last renewed. If the sync stops with "Instagram
rejected the access token", create a new token and save it.

## Writing the caption

The first line becomes the product name. The price is read from anywhere in the caption:

| Caption text | Price |
|---|---|
| `Giá: 350k` | 350,000 |
| `Giá 1.250.000đ` | 1,250,000 |
| `Price: $12.50` | 12.50 |
| `120.000 VND` | 120,000 |

Posts without a price are imported as published products. The shop shows the contact label (default: "Liên hệ") where the price would be, and the price appears once a caption has one.
Hashtags become product tags. The second line of the caption is the short description on the shop page.

## Automatic sync

- The sync runs on the schedule set on the sync page. WordPress runs scheduled tasks when someone visits the
  site, so a quiet site can run late. For a reliable schedule, add a server cron job that calls
  `https://your-domain/wp-cron.php?doing_wp_cron` every 15 minutes.

## Troubleshooting

| Message | What to do |
|---|---|
| Add the Apify token and the Instagram username | Fill in both fields and click **Save settings**. |
| Apify rejected the token | Copy the token again from Apify > Settings > API & Integrations. |
| Apify returned HTTP 402 or a usage message | Check your Apify plan and usage limit. |
| Could not reach Apify | The run took too long or the server has no internet access. Try **Sync now** again. |
| The account has at least as many posts as the limit | Raise **Posts per sync** to include all posts. |
| No Instagram access token is saved yet | Official API: paste the token and click **Save settings**. |
| Instagram rejected the access token | Official API: the token expired or was revoked. Create a new one and save it. |
| Product is a draft | The post was deleted on Instagram (see **When a post is deleted on Instagram**), or you drafted the product yourself. Products without a price are published. |
| Image could not be imported | Sync again later. |

## What was tested

The Apify path was tested on a local WordPress and WooCommerce install, with Apify's responses faked. The
tests cover the request sent to Apify, the first import, repeated syncs, the full-list guard, deleted posts,
Apify errors, and trashed products. The mapping from Apify's output fields is tested on its own.

The official API path was tested the same way, with Instagram's responses faked. The tests cover token
refresh and a rejected token.

Neither path has been run against the live service or a real Instagram account. Run **Test connection** and
**Sync now** on the live site to confirm.
