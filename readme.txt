=== Cart PDF - Quote PDF for WooCommerce + Drag and Drop Template Builder ===
Contributors: addonsorg
Tags: woocommerce, cart pdf, request a quote, quote pdf, b2b
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customers download the WooCommerce cart as a PDF and request a quote. You answer with your own prices and email the quote as a PDF.

== Description ==

**Cart PDF** adds two buttons to your WooCommerce shop: **Download quote PDF** and **Request a quote**. The first button saves the cart, or one product, as a PDF in your own design. The second button opens a form, and the request arrives under **WooCommerce > Quote Requests**. There you change prices and quantities, add a discount, shipping or tax, and send the quote by email, with the PDF attached. The design of the PDF is a template from the drag and drop builder of the free plugin PDF Invoice for WooCommerce, which this plugin needs. So a company gets a quote on paper before it orders, and you keep every request, its status and its history in one list.

[youtube https://www.youtube.com/watch?v=whkXIzmROqI]

**Documentation:** <https://pdf.add-ons.org/document-pdf-invoices-packing-slips-for-woocommerce-drag-and-drop-template-builder/>  
**Demo:** <https://demo.add-ons.org/cartpdf/cart/?add-to-cart=19,20,26,27>  

= Perfect for =

* Shops that sell to companies: the buyer needs a quote on paper, for the boss or for the accounting department
* Customers who want to save or print their cart before they order
* Expensive or custom products: a quote for one product, straight from the product page
* Bulk orders: a quote button on any page, with a shortcode
* Requests by phone: the shop writes the quote itself and emails it
* Quotes only for large carts, for some user roles or for some products

= Features =

* **Download quote PDF**: the cart as a PDF file, with the products, their SKUs, prices and quantities, and the totals. A template with the customer placeholders prints the name and the address of a logged-in customer. The cart stays as it is.
* **Request a quote**: a popup form with name, email, phone, company and a note. Name and email are filled in for logged-in customers. Phone, company and note can each be required, optional or hidden. The title, the text, the button text and the message after sending are yours.
* **WooCommerce > Quote Requests**: a list with the status, the date, the customer, the items, the total, the date until the quote is valid and a **Download** button for the PDF. New requests show as a red number in the menu. A new request is valid for 30 days.
* **The quote editor**: change the price and the quantity of every line, add products with a search, add a discount in percent, a shipping amount and a tax line, and set the status: Pending, Sent to Customer, Accepted or Declined. **Quote Notes** keep the history, and you can add your own notes.
* **Email the quote**: one click sends the quote to the customer, with the PDF attached. It is a WooCommerce email, **Price Quote**, with its own subject, heading and text under **WooCommerce > Settings > Emails**.
* **Add New Quote Request**: write a quote yourself, for example after a phone call. The customer does not need an account.
* **Product page**: both buttons on single product pages, in one of five positions. The PDF and the request are about this product, with the chosen variation and quantity. Nothing goes into the cart.
* **Shortcode** `[cart_pdf_button]` for any page: the buttons of the cart, or of one product with `product_id`. Other attributes: `template_id`, `download`, `quote`, `download_label`, `quote_label` and `class`.
* **Block cart**: the block **Cart PDF & Quote Buttons** shows the buttons in the cart totals. The plugin adds it to your Cart page once, by itself. Classic cart and checkout pages get the buttons from the settings page.
* **Conditional Logic**: show or hide the buttons by user role, login status, cart subtotal, number of items, a product or a category in the cart, or a coupon. All rules must match, or any of them.
* **Your design**: the PDF comes from a template of the drag and drop builder, with your logo, texts and tables, and placeholders for the number and the date of the quote, the products, the customer and the totals. One default template for the shop, and another template for a single quote if you like.
* **Each button on its own**: switch the download button or the quote button off, change both labels, and give the buttons of the product page and of the shortcode your own CSS class.
* **Safe links**: every quote has its own secret key. A quote PDF opens for a shop manager, or with the link that the customer got. The public form has a spam trap and a limit of 5 requests in 10 minutes for one address.
* File names that say what they are: `cart-quote.pdf`, `quote-123.pdf` and `quote-product-name.pdf`.
* Declared compatible with High-Performance Order Storage.

= How to use it =

1. Install and activate the free plugin **PDF Invoice for WooCommerce**, and then this plugin. On activation, the plugin makes a sample quote template.
2. Go to **PDF Templates**, and open the template. Put in your logo and your address, and arrange the blocks for the number, the products, the customer and the totals.
3. Go to **WooCommerce > Settings > Cart PDF & Quote**. Choose the **Default PDF Template**, and tick **Download PDF Button** and **Request a Quote Button**. The box at the top tells you if the buttons are in your Cart page.
4. For the product page, open the section **Single Product Page**, and tick **Enable on Single Product Page**. For the form, open **Quote Request Form**.
5. When a customer asks for a quote, **WooCommerce > Quote Requests** shows a red number. Open the request, change the prices, add a discount or shipping, and click on **Update**.
6. Click on **Email the quote**. The customer gets the email with the PDF, and the status changes to **Sent to Customer**. When the customer agrees, set the status to **Accepted**.

== Installation ==

1. In WordPress, go to **Plugins > Add Plugin**, and search for "Cart PDF Quote PDF".
2. Click on **Install Now**, and then on **Activate**. WooCommerce and PDF Invoice for WooCommerce must be active too.
3. Open **WooCommerce > Settings > Cart PDF & Quote**.

== Screenshots ==

1. The cart with the two buttons: Download quote PDF and Request a quote
2. The cart as a PDF, in the design of the shop
3. The form of a quote request, with phone, company and a note
4. The list of quote requests, with status, customer, items, total and the date until each quote is valid
5. The quote editor: a discount of 10% and a shipping amount change the total
6. The email to the customer, with the PDF of the quote attached
7. The buttons on a product page, for the chosen variation and quantity
8. Conditional Logic: the buttons only show for carts of at least 500

== Frequently Asked Questions ==

= Which other plugins does it need? =

WooCommerce, and the free plugin **PDF Invoice for WooCommerce**, version 7.3.0 or newer. It brings the drag and drop builder for the PDF templates. Without it, the buttons do not show, and the dashboard tells you why.

= Does the plugin send emails by itself? =

No. The customer gets the quote when you click on **Email the quote** in the request. A new request shows as a red number next to **Quote Requests** in the menu, so look at the menu from time to time.

= Is a quote an order? =

No. A quote is a document with prices, and the plugin does not turn it into an order. For the agreed price, give the customer a coupon, or create the order by hand under **WooCommerce > Orders**.

= The buttons are missing on my checkout page. Why? =

On a block checkout, the buttons do not appear by themselves. Add the block **Cart PDF & Quote Buttons**, or the shortcode `[cart_pdf_button]`, to that page. The box at the top of the settings page says which kind of cart and checkout page your shop has.

= Can a guest ask for a quote? =

Yes. A guest types the name and the email address into the form. The PDF of the cart of a guest has no name and no address, because there is no account to read them from.

= Who can open the PDF of a quote? =

Shop managers, and whoever has the link of that quote. The link holds a secret key that is different for every quote. Without the key, the PDF does not open.

= Can I write a quote without a request? =

Yes. Go to **WooCommerce > Quote Requests**, and click on **Add New Quote Request**. Add products with the search, type the name and the email address of the customer, click on **Publish**, and then on **Email the quote**.

= How do I show the buttons only for some carts or customers? =

Switch on **Conditional Logic** under **WooCommerce > Settings > Cart PDF & Quote**. Choose **Show** or **Hide**, and add rules, for example Cart Subtotal at least 500, or a user role. In the block cart, a rule is checked when the page loads, so a change of the cart counts after the next page load.

= How do I put the buttons on another page? =

Use the shortcode `[cart_pdf_button]`. Without attributes, the buttons are about the cart. With `product_id="123"`, they are about that product. With `download="no"` or `quote="no"`, one button stays away, and `quote_label="..."` changes the text.

= How long is a quote valid? =

A new request is valid for 30 days. You can change the date in the request, in the field **Valid until**. The date is printed on the PDF of the quote and in the email.

== Changelog ==

= 2.1.0 =
* Fixed: Security: a quote PDF now opens only for a shop manager, or with the secret key in the link of the customer.
* Fixed: Security: only shop managers can see and change quotes and their notes now, and quote notes are kept out of the comments feed of the site.
* Fixed: "Email the quote" sent the email without the PDF. The PDF is attached now.
* Fixed: The totals of a saved request ignored coupons, tax, shipping and variations. They now come from the calculated cart.
* Fixed: The PDF of the cart printed the number and the date of a sample order, and for guests a sample customer. Now it reads "Quote" with the date of today, has the same layout as a quote, shows the shipping row, and leaves the customer empty for a guest.
* Fixed: On the product page, the chosen variation and quantity now reach the PDF and the request. The PDF of a product prints the logged-in customer.
* Fixed: The Download link in the list of quotes showed sample rows in place of the quote.
* Fixed: The block ignored the switches and the labels of the settings page.
* Fixed: In the quote editor, a line with the price 0 went back to the catalogue price, a product name with quotes was cut, and the variation was lost on save. The product search no longer shows the answer of an older search.
* Fixed: After "Email the quote", the open editor shows the new status and the new note at once. A quote that is Accepted or Declined keeps its status when you email it again.
* Fixed: After a request, the popup shows the thank-you message and the PDF link alone. Before, the empty form stayed below them.
* Fixed: The display rules "Product in Cart" and "Product Category" used the wrong product on product pages.
* Added: The shortcode [cart_pdf_button], with the attributes product_id, template_id, download, quote, download_label, quote_label and class.
* Added: A spam trap and a limit of requests for the public form. Text typed by a visitor is cleaned before it reaches the PDF.
* Added: File names cart-quote.pdf, quote-123.pdf and quote-product-name.pdf.
* Changed: The plugin needs PDF Invoice for WooCommerce 7.3.0 or newer. Without it, no buttons are shown, and the dashboard shows a notice.
* Changed: The plugin adds its block to the Cart page only when a shop manager opens the dashboard, and no longer on requests of visitors.
* Changed: The settings page names the block "Cart PDF & Quote Buttons", and says that a block checkout needs the block or the shortcode.
* Changed: Declared compatible with High-Performance Order Storage and the cart and checkout blocks.
* Tested with WordPress 7.2 and WooCommerce 11.4.

= 2.0.0 =
- Added: Single Product Page integration tab (Download PDF & Request a Quote directly from product pages).
- Added: Full B2B "Request a Quote" system with popup modal and backend quote management.
- Added: WooCommerce automated email notifications with PDF quote attachment.
- Added: Native Gutenberg Block ("Cart Download PDF") for Block themes and Full Site Editing.
- Added: Support for checkout page placement.
- Added: Restore cart from quote feature.
- Improved: Enhanced PDF rendering engine and RTL/Multilingual font support.
- Improved: Theme integration guide for Storefront, classic, and block themes.

= 1.1.1 =
- Added: Button download option on the WooCommerce Checkout page.

= 1.0.2 =
- Fixed: Initial setup and settings loading.

= 1.0.1 =
- Initial release with Drag-and-Drop Cart PDF Template Builder.
