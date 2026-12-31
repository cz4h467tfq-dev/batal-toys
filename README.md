# Batal Toys

Online shop for Batal Toys in Wadi Chahrour, Lebanon. English and Arabic, orders by WhatsApp, pick up and pay cash.

- `index.html` is the shop
- `admin.html` is the owner's editor
- `api.php` saves the toys, texts and photos in `data/` and `media/` (no database)

## Testing on GitHub

GitHub cannot run PHP. On a `github.io` address the shop shows the starting toys with a "Test version" bar, and the editor opens as a trial that saves nothing. Use it for testing only: GitHub Pages does not allow online shops, so turn Pages off once the real site is up.

## Putting it online

1. Get hosting with PHP 7.4 or newer and a domain, with https on.
2. Upload these files into `public_html`.
3. In `config.php` on the hosting, type a secret setup code.
4. Open `your-domain/admin.html`, enter the code and choose the password straight away.
5. In Details, add the WhatsApp number.

Never delete or overwrite `data/` and `media/` when updating. They hold the live shop.
