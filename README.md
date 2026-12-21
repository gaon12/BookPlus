# BookPlus

BookPlus adds a book details card to MediaWiki's `Special:BookSources` page (`특수:책찾기` in Korean). The card shows the title, authors, publisher, publication date, page count, ISBN, description, and cover when the source provides them. MediaWiki's search form and usual book source links remain available. If no provider has a record or the APIs are down, the page still shows those links.

![BookPlus in Vector on MediaWiki 1.47](docs/screenshots/vector-2022-light-en.png)

[Dark mode](docs/screenshots/vector-2022-dark-en.png) · [Mobile in Korean](docs/screenshots/minerva-light-ko.png) · [Change log](CHANGELOG.md)

## Installation

BookPlus requires MediaWiki 1.47.0 or later and PHP 8.3 or later. If you run an older wiki, upgrade MediaWiki before installing this version of BookPlus.

From the root of your MediaWiki installation, run the following command.

```sh
git clone https://github.com/gaon12/BookPlus.git extensions/BookPlus
```

Alternatively, use **Code → Download ZIP** on [GitHub](https://github.com/gaon12/BookPlus). Extract the archive into `extensions/` and rename the extracted folder to `BookPlus`. Check that `extensions/BookPlus/extension.json` exists.

Add the following to `LocalSettings.php`.

```php
wfLoadExtension( 'BookPlus' );
```

Check `Special:Version` for BookPlus, then open `Special:BookSources/9780980200447` to try an ISBN. The default configuration works without API keys. Composer is only needed for development. The extension uses MediaWiki's [BookInformation hook](https://www.mediawiki.org/wiki/Manual:Hooks/BookInformation). It needs no database updates.

The book card and the unavailable message use [Codex](https://www.mediawiki.org/wiki/Codex) components through ResourceLoader. On a skin with light, dark, and automatic settings, BookPlus follows the selected appearance. The interface is available in English, Korean, Japanese, French, and German. MediaWiki selects the translation, and missing translations use its normal fallback. Titles and other metadata stay in the language supplied by the catalog.

## How the page loads

![BookPlus loading the first matching edition](docs/screenshots/loading.png)

The page renders its search form and standard source links without waiting for external catalogs. With JavaScript enabled, a loading skeleton marks the book card. The first matching record replaces the text placeholders immediately. Only the cover area continues loading if a separate cover lookup is needed. Reduced-motion preferences disable the pulse animation. With JavaScript disabled, the standard MediaWiki page remains usable and BookPlus makes no external requests.

The ResourceLoader module calls the wiki’s read-only Action API with `action=bookplus&isbn=9780980200447&format=json&formatversion=2`. When the response includes `bookplus.covercontinue`, the client passes that value as `covercontinue` with the same ISBN. This signed value limits the second request to the remaining providers and expires at the original deadline. API keys stay on the wiki server. The eight-second budget covers catalog lookups, excluding browser image transfer and page rendering.

Select the cover with a click, tap, Enter or Space to open a larger view. Close it with Escape, the close button or a click outside the image. When Open Library or Google Books supplies a larger image, the browser requests it only when the viewer opens. If it is unavailable, the viewer keeps the original image.

## Providers

For each valid ISBN, BookPlus searches in this order.

1. Try the providers for the longest matching ISBN-13 prefix. If no prefix matches, use the default country when configured.
2. Try the worldwide providers in the order listed in `$wgBookPlusWorldwideProviders`.
3. Try the remaining providers in the order listed in `$wgBookPlusCountryProviders`.

BookPlus keeps the bibliographic details from the first exact edition. A missing record or a provider error moves the search to the next catalog. Each provider ID is tried at most once, including cover requests. The lookup has an eight-second budget. HTTP timeouts shrink as the deadline approaches, and no new requests start after it.

An ISBN can reach any enabled catalog, even if its prefix maps to a different country. To prevent requests to a provider, remove its ID from every country and worldwide list.

When that edition has no cover URL, BookPlus continues in the same order through the remaining providers that can return covers. It takes the first cover for the same ISBN, links to its source separately, and keeps the original title, authors and publisher. For example, a record from NDL can use a cover from openBD. If the search runs out of time or finds no cover, the card shows a book icon. A URL that later fails to load in the browser does not trigger another catalog search.

| Catalog | Provider ID | Default ISBN prefixes | API key |
| --- | --- | --- | --- |
| National Library of Korea | `nlk` | `97889`, `97911` | Required |
| [Kakao Book Search](https://developers.kakao.com/docs/ko/daum-search/dev-guide#search-book), Korea | `kakao` | `97889`, `97911` | Required |
| [National Diet Library](https://ndlsearch.ndl.go.jp/en/help/api), Japan | `ndl` | `9784` | None |
| [openBD](https://openbd.jp/), Japan | `openbd` | `9784` | None |
| [National Library of France](https://api.bnf.fr/fr/api-sru-catalogue-general), France | `bnf` | `9782`, `97910` | None |
| [German National Library](https://www.dnb.de/sru), Germany | `dnb` | `9783` | None |
| Google Books | `google-books` | Worldwide fallback | Required |
| Open Library | `open-library` | Worldwide fallback | None |

### Set catalog priorities in LocalSettings.php

The settings below reproduce the default catalog priorities. Each configured map or list replaces its defaults. Include all entries you want to use. Set both provider lists to `[]` to disable all outbound catalog lookups. Remove a country entry or set its list to `[]` to skip its catalog. Set `$wgBookPlusDefaultCountry` to a country code to try that catalog for ISBNs without a prefix match. The default is an empty string, which tries worldwide providers first for those ISBNs.

```php
$wgBookPlusIsbnCountries = [
	'9782' => 'FR',
	'9783' => 'DE',
	'9784' => 'JP',
	'97889' => 'KR',
	'97910' => 'FR',
	'97911' => 'KR',
];
$wgBookPlusCountryProviders = [
	'KR' => [ 'nlk', 'kakao' ],
	'JP' => [ 'ndl', 'openbd' ],
	'FR' => [ 'bnf' ],
	'DE' => [ 'dnb' ],
];
$wgBookPlusDefaultCountry = '';
$wgBookPlusWorldwideProviders = [ 'google-books', 'open-library' ];
```

The prefix map can include longer publisher prefixes when they need a different catalog. For example, a more specific `9782…` entry overrides the broad French-language `9782` entry. Provider IDs that are unavailable, including providers awaiting an API key, are skipped.

The NDL provider uses the National Diet Library's own catalog dataset. Follow the [NDL Search API terms](https://ndlsearch.ndl.go.jp/en/help/api). The French and German providers use their public SRU catalog APIs.

### National Library of Korea

Get a key for the [National Library of Korea ISBN metadata API](https://www.nl.go.kr/NL/contents/N31101030500.do). Set the key in `LocalSettings.php`.

```php
$wgBookPlusNationalLibraryOfKoreaApiKey = getenv( 'BOOKPLUS_NLK_API_KEY' ) ?: '';
```

Set `BOOKPLUS_NLK_API_KEY` in the environment of the PHP process serving the test wiki. Keep the value out of the repository and chat messages. This provider has priority for the Korean registration groups `978-89` and `979-11`. The page labels the date supplied by the library as the expected publication date. Try `Special:BookSources/9791195866786` with a configured key and check that the card links to the National Library of Korea.

### openBD

[openBD](https://openbd.jp/) needs no key. BookPlus tries it after NDL for Japanese ISBNs. If you override the country lists, add `openbd` to the `JP` list. Use openBD data and covers only to introduce or promote books and honor removal requests.

To check the integration on a test wiki, temporarily put `openbd` first in the `JP` list. Open `Special:BookSources/9784101010014` and look for *吾輩は猫である* with a link to Hanmoto. Restore your preferred order after testing.

### Kakao Book Search

BookPlus tries [Kakao Book Search](https://developers.kakao.com/docs/ko/daum-search/dev-guide#search-book) after the National Library of Korea for Korean ISBNs. If you override the country lists, add `kakao` to the `KR` list.

1. In [Kakao Developers](https://developers.kakao.com/docs/ko/app-setting/app), select your app and open **앱 → 플랫폼 키 → REST API 키**. JavaScript and native app keys can cause HTTP 401 errors.
2. Set `BOOKPLUS_KAKAO_REST_API_KEY` in the environment of the PHP process serving the wiki. Keep the key out of source control.
3. Add the following line to `LocalSettings.php`. BookPlus skips Kakao when the key is empty.

```php
$wgBookPlusKakaoRestApiKey = getenv( 'BOOKPLUS_KAKAO_REST_API_KEY' ) ?: '';
```

On a test wiki, temporarily put `kakao` first in the `KR` list and open `Special:BookSources/9788996991342`. Check for *미움받을 용기*, its cover and the Daum source link. A different source means another provider supplied the record. Restore your preferred order after testing.

### Google Books

To use [Google Books](https://developers.google.com/books/docs/v1/using), enable the Books API in your Google Cloud project and set its API key in `LocalSettings.php`. Read the key from an environment variable to keep it out of source control.

```php
$wgBookPlusGoogleBooksApiKey = getenv( 'BOOKPLUS_GOOGLE_BOOKS_API_KEY' ) ?: '';
```

Google Books results link to the edition on Google Books and display its attribution graphic. Open Library can supply a result if the edition is missing or Google Books is unavailable.

### Open Library

[Open Library](https://openlibrary.org/dev/docs/api/books) provides worldwide lookups without an API key. Set MediaWiki's `$wgHTTPUserAgentContact` to your operator contact address so Open Library can identify your wiki's requests. Follow its [API usage guidelines](https://openlibrary.org/developers/api).

### Request limits

Both metadata and cover requests count toward MediaWiki’s `bookplus` rate limit. The defaults are 30 requests per minute per IP for anonymous and new users, and 60 per minute per registered account. A lookup can use two requests and contact multiple catalogs. These limits do not replace upstream service quotas. MediaWiki needs a working rate-limit cache shared across requests. Its standard exemptions apply.

To change the limits in `LocalSettings.php`, set the maximum request count and window in seconds for each group. For example, to allow 20 requests per IP and 40 per account per minute, use the following settings.

```php
$wgRateLimits['bookplus']['ip'] = [ 20, 60 ];
$wgRateLimits['bookplus']['user'] = [ 40, 60 ];
```

On an isolated test wiki with a working cache, set both provider lists to an empty array and set the IP limit to `[ 1, 60 ]`. Send two anonymous `action=bookplus` requests for valid ISBNs within a minute. The first should return `found: false` and the second should report `ratelimited`. Restore your settings after testing.

### Privacy and caching

An API lookup from a valid ISBN page can send the normalized ISBN to multiple external catalogs, including for cover lookup. Requests originate from the wiki server and include its user agent and the relevant API key when required. BookPlus does not include the reader’s account name or cookies in catalog queries.

The reader’s browser requests covers and attribution graphics directly from external hosts. These hosts receive the reader’s IP address and browser request headers. The images use a no-referrer policy. Review the providers’ terms and disclose these requests in your wiki’s privacy notice. To restrict providers, remove their IDs from both settings lists.

BookPlus uses MediaWiki's shared cache for Open Library and the NDL, French, and German catalogs. The cache keeps a match for one day, a miss for 15 minutes, or an upstream failure for one minute. Expiration of the shared lookup deadline is not cached as a catalog failure. Kakao, openBD, Google Books and National Library of Korea lookups run without shared caching.

## Add a provider

1. Create a class in `includes/Provider/` that implements `BookProvider`. Its input is a valid ISBN-13, including searches entered as an equivalent ISBN-10.
2. Use `CatalogClient::getJson()` or `CatalogClient::getXml()` with the provider's fixed HTTPS endpoint. Map only the matching edition to a `Book`. Use `Book::httpsUrl()` to restrict any link or cover URL from the response to known provider hosts.
3. Return `null` for unsupported ISBNs and missing matches. Use `ProviderUnavailable` for upstream failures so the lookup can try the next provider.
4. Add the source link message to `i18n/en.json` and `i18n/qqq.json`, and translate it in the supported languages. Register a stable provider ID in `includes/ServiceWiring.php`. Use `CachedBookProvider` if the provider permits caching. Add the provider ID to the applicable country or worldwide list in `LocalSettings.php` or in the defaults in `extension.json`.
5. Add a unit test with representative responses and document any key, attribution, or usage requirements here.

## Development

Run `composer install` to install the development tools. Run `composer format` to apply the PHP coding style and `composer lint` to check it. Run `composer test` for the BookPlus unit tests, which use mock HTTP responses and need no wiki database or API keys.

## License

BookPlus is released under the [MIT License](LICENSE).
