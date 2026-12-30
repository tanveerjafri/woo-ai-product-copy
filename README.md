# AI Product Copy for WooCommerce

Claude writes your product descriptions, short descriptions and image alt text from the product's own data and photo. **Nothing goes live until you read it and approve it**, and every approved change can be undone.

Made for stores with hundreds of products that have a title, a price and a photo but no real description, and for the agencies that look after them.

## How it works

1. Open **Products > AI Product Copy**. Filters show products with no description, no short description, or a main image without alt text, so you start where it matters.
2. Tick the products and press **Write suggestions for selected**. Claude writes one product at a time, so large batches don't time out.
3. Review each suggestion next to the current text. Edit it in place, **Approve and save**, **Write again**, or **Discard**.
4. Changed your mind? **Undo** puts the previous text and alt text back.

Suggestions are stored separately until you approve them, so your live store never shows unreviewed AI text.

## What Claude gets, and what it's told

For each product it reads the name, current description and short description, categories, tags, attributes, price, weight and size, and (optional) the main photo, so it can describe what the product really looks like and write accurate alt text.

It is told to:

- use only facts from the product data and the photo, and never invent specs, materials, sizes, certifications, guarantees, reviews or prices,
- skip hype words and exclamation marks,
- follow your **brand voice** and **language** settings,
- write the description as simple HTML (paragraphs, a short feature list, bold) at the length you choose.

Product data is passed as data, with an instruction to ignore any instructions inside it. The answer must match a fixed JSON format, and everything is sanitized before it's saved (`wp_kses` for the description).

Nothing about customers or orders is ever sent.

## Settings

| Setting | Options |
|---|---|
| Anthropic API key | Saved in the settings, or `define( 'WAPC_ANTHROPIC_API_KEY', 'sk-ant-...' );` in `wp-config.php` |
| Model | Claude Opus 5.6 (best writing), Claude Sonnet 5.6, or Claude Haiku 5.5 (lowest cost for large catalogs) |
| Write | Description, short description, main image alt text |
| Description length | Short (60 to 100 words), medium (120 to 200) or long (250 to 400) |
| Brand voice | Free text, for example "friendly, British English, short sentences" |
| Language | Any language; empty uses the site language |
| Product photo | Send the main photo or not |

Create an API key in the [Claude Console](https://platform.claude.com/). Requests are billed to your Anthropic account. Some newer models need 30-day data retention on the account; if yours uses zero data retention and requests are refused, pick another model.

## Requirements

- WordPress 6.4 or newer, PHP 7.4 or newer
- WooCommerce 8.0 or newer (compatible with HPOS and the block Cart and Checkout; the plugin only touches products)

## Install

1. Download this repository as a zip, or copy the `ai-product-copy` folder into `wp-content/plugins/`.
2. Activate **AI Product Copy for WooCommerce**.
3. Add your API key under **Products > AI Product Copy > Settings**.

## For developers

| Hook | Use |
|---|---|
| `wapc_product_facts` | Add or remove the facts sent for a product, for example a custom field with materials. |
| `wapc_models` | Change the models offered. |
| `wapc_capability` | Who can use the screen (default `edit_products`). |

Suggestions live in the `_wapc_suggestion` product meta, and the text from before the last approval in `_wapc_previous`. Deleting the plugin removes both and its settings; approved text stays on your products.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Author

Built by [Tanveer Jafri](https://tanveerjafri.com), WooCommerce developer with 8 years and more than 400 projects. Need help with your store? [Get in touch](https://tanveerjafri.com/contact/).
