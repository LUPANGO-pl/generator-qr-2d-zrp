# Generator QR do przelewu

Wtyczka WordPress wyświetla dane odbiorcy i generuje kod przelewu w standardzie 2D ZBP. Obraz PNG powstaje na serwerze witryny. Skanowanie i zatwierdzenie odbywa się w aplikacji bankowej płatnika.

## Instalacja

1. W WordPressie 6.4 lub nowszym z PHP 8.2 lub nowszym wybierz **Wtyczki → Dodaj wtyczkę → Wyślij wtyczkę na serwer**. Wgraj pełną paczkę `generator-qr-2d-zrp.zip` i włącz wtyczkę.
2. Przejdź do **Ustawienia → Generator QR do przelewu**. Zapisz nazwę, numer rachunku (NRB), tytuł oraz opcjonalny NIP i kwotę domyślną. Wybierz jasny albo ciemny wygląd i ustaw **Kolor tła wyboru kwoty** z palety lub wpisz kod HEX RGB, np. `#b9d4ff`. Wtyczka automatycznie dobiera kontrastowy kolor tekstu listy.
3. Wpisz np. `25|50|100|200|inna` w polu dodatkowych kwot. Kwota domyślna jest pierwsza na liście. Identyczne kwoty pojawią się tylko raz. Pusta kwota domyślna umożliwia wpisanie kwoty już w aplikacji bankowej. Pozycja `inna` pozwala wpisać dodatnią liczbę pełnych złotych na stronie.
4. Wstaw blok **Shortcode** z `[QR2DZBP]`. Otwórz stronę i porównaj dane z odczytem w używanej aplikacji bankowej przed publikacją.

Nazwa ma do 20 znaków, tytuł do 32, NRB 26 cyfr z poprawną sumą kontrolną, a opcjonalny NIP 10 cyfr. Cały ciąg ma do 160 znaków. Kwoty są zapisywane w groszach, z co najmniej sześcioma cyframi. Przy dłuższych kwotach wykorzystywane jest miejsce pustego pola rezerwy 3. Własna kwota obsługuje do 28 cyfr w pełnych złotych. Aplikacja bankowa może stosować własne limity kwot. Wtyczka generuje obrazy 250 × 250 px z korekcją L, marginesem co najmniej czterech modułów i zawartością UTF-8. [Rekomendacja ZBP, rozdziały 2–3](https://www.zbp.pl/getmedia/1d7fef90-d193-4a2d-a1c3-ffdf1b0e0649/2013-12-03_-_Rekomendacja_-_Standard_2D)

## Ochrona numeru rachunku

Zapis ustawień jest dostępny dla użytkowników z `manage_options`. WordPress sprawdza uprawnienia i token formularza. Publiczny punkt odczytu przyjmuje wybór kwoty. Dane odbiorcy, tekst zakodowany w obrazie i obraz pochodzą z tego samego odczytu ustawień. Publiczna strona pobiera aktualne dane przy otwarciu, także gdy HTML strony pochodzi z pamięci podręcznej. Przy zmianie ustawień podczas wyświetlania strony kolejny wybór kwoty wymaga jej odświeżenia. Do działania potrzebny jest JavaScript i dostęp z tej samej domeny do `wp-admin/admin-ajax.php`. Jeśli witryna ma własne CSP, reguła `img-src` powinna dopuszczać `data:` dla osadzonego PNG.

Dodatkową blokadę można włączyć w `wp-config.php`, wpisując tam zaufany, 26-cyfrowy NRB zgodny z ustawieniami. Zmiana numeru wymaga wtedy zmiany konfiguracji serwera oraz ustawień WordPressa. Przy rozbieżności wtyczka odmawia wygenerowania kodu.

```php
define('QR2DZBP_LOCKED_NRB', 'TU_WPISZ_26_CYFR_NR_B');
```

Blokada obejmuje generowanie w tej wtyczce. Osoba posiadająca kontrolę nad kodem serwera, inną wtyczką pozwalającą wykonywać PHP lub JavaScriptem strony może podmienić treść dostarczaną użytkownikowi. Używaj HTTPS i porównuj NRB z zaufanym źródłem przed zatwierdzeniem przelewu.

## Rozwój

Repozytorium zawiera źródła, `composer.lock` i testy GitHub Actions. Gotowy ZIP jest dostępny w artefakcie `generator-qr-2d-zrp` pomyślnych uruchomień w zakładce **Actions**. Zależności instalują się poleceniem `composer install --no-dev --no-plugins --no-scripts`. Test uruchamia się poleceniem `php tests/payment.php`. Archiwum ze źródłami z GitHuba wymaga wcześniejszej instalacji zależności.
