# BookPlus change log

## 0.1.0 (stable)

Initial release for MediaWiki 1.47+ and PHP 8.3+. No database migration is required.

- Show a book card on `Special:BookSources` while preserving the search form and source links.
- Load metadata and missing covers asynchronously through the MediaWiki Action API. Respect reduced motion and keep the native search usable without JavaScript.
- Match ISBN-10 and ISBN-13 editions across eight configurable catalogs. Try the preferred country, worldwide services and remaining countries in order.
- Keep the first record and fill missing covers from another exact match. Link to the cover source separately.
- Enlarge covers on demand in a keyboard-accessible viewer and use higher-resolution images when available.
- Limit catalog searches to an eight-second budget and skip duplicate requests.
- Support English, French, German, Japanese and Korean interfaces, including dark mode and mobile layouts.

Review [privacy and caching](README.md#privacy-and-caching) before enabling external services.
