# BookPlus

BookPlus adds a book details card to MediaWiki's `Special:BookSources` page (`특수:책찾기` in Korean). The card shows the title, authors, publisher, publication date, page count, ISBN, and cover when the source provides them. MediaWiki's search form and usual book source links remain available. If the provider has no record or is down, the page still shows those links.

## Installation

Put this repository in `extensions/BookPlus` on MediaWiki 1.43 or later. Add the following to `LocalSettings.php`.

```php
wfLoadExtension( 'BookPlus' );
```

Open `Special:BookSources/9780980200447` to try an ISBN. The extension uses MediaWiki's [BookInformation hook](https://www.mediawiki.org/wiki/Manual:Hooks/BookInformation). It needs no database updates.

## Open Library

[Open Library](https://openlibrary.org/dev/docs/api/books) provides worldwide lookups without an API key. Set MediaWiki's `$wgHTTPUserAgentContact` to your operator contact address so Open Library can identify your wiki's requests. Follow its [API usage guidelines](https://openlibrary.org/developers/api).

Lookups run on the server. The API receives the normalized ISBN and the server's HTTP user agent. If a cover is shown, the reader's browser loads it from the provider without a referrer. Providers with shared caching store a match for one day, a miss for 15 minutes, or an upstream failure for one minute.

## Add a provider

1. Create a class in `includes/Provider/` that implements `BookProvider`. Its input is a valid ISBN-13, including searches entered as an equivalent ISBN-10.
2. Use `JsonClient` with the provider's fixed HTTPS API endpoint. Map only the matching edition to a `Book`. Use `Book::httpsUrl()` to restrict any link or cover URL from the response to known provider hosts.
3. Return `null` for unsupported ISBNs and missing matches. Use `ProviderUnavailable` for upstream failures so the lookup can try the next provider.
4. Add the source link message to `i18n/en.json`, `i18n/ko.json`, and `i18n/qqq.json`. Register the provider in priority order in `includes/ServiceWiring.php`. Use `CachedBookProvider` if the provider permits caching.
5. Add a unit test with representative responses and document any key, attribution, or usage requirements here.

## Development

Run `composer install` to install the development tools. Run `composer format` to apply the PHP coding style and `composer lint` to check it. Run `composer test` for the BookPlus unit tests, which use mock HTTP responses and need no wiki database or API keys.
