# Tpay Prestashop Module

## Wymagania

- PHP w wersji co najmniej 7.1
- PrestaShop w minimalnej wersji 1.7.7.5
- Dostępna waluta PLN (dla przelewów bankowych online)**

## Instalacja modułu

1. Pobierz moduł na dysk twardy i zaloguj się do panelu administracyjnego Prestashop
2. Przejdź do Sekcji Ulepszenia -> Moduły -> Menedżer modułów i wybierz opcję załaduj moduł
3. Wybierz pobrany plik i zainstaluj

## KONFIGURACJA MODUŁU

### Główne ustawienia
1. ID Klienta: Twój identyfikator sprzedawcy w systemie Tpay.com
2. Sekretny Klucz - hasło do wygenerowanego klucza API
3. Powiadomienia klucz bezpieczeństwa - Kod zabezpieczający jest dostępny w Panelu sprzedawcy w zakładce Ustawienia -> Powiadomienia -> bezpieczeństwo
4. Użyj środowiska testowego
5. Email dotyczączy powiadomień
6. Dopłata za korzystanie z płatności - Tworzy produkt o określonej dopłacie która jest dodawana do zamówienia jako osobna pozycja
    1. Rodzaj rozliczenia kwota, procent
    2. Wartość dopłaty
7. Widoczność kanałów płatności
8. Inne ustawienia są opcjonalne i zależą od konkretnych wymagań
   Kliknij przycisk Zapisz

### Widoczność kanałów płatności
- Wybierz kanały płatności które mają się wyświetlać na głównej liście

### Karty kredytowe
1. Pokaż karty kredytowe w głównym widoku listy płatności
2. RSA key - Kod zabezpieczający jest dostępny w Panelu sprzedawcy w zakładce Płatności kartami -> API -> Klucz publiczny RSA


### Statusy płatności
1. Użyj statusów zdefiniowanych przez tpay
2. Dostępne statusy dla płatności
    - opłacona płatność
    - oczekująca płatność
    - niepoprawna płatność

### Własny certyfikat root CA powiadomień (środowisko testowe, rotacja root CA)

Powiadomienia Tpay są podpisane (JWS). Moduł sprawdza, czy certyfikat podpisujący został wystawiony przez root CA Tpay.
Domyślnie biblioteka `tpay-openapi-php` pobiera certyfikat CA Tpay ze stałego adresu Tpay (`/x509/tpay-jws-root.pem`
na hoście środowiska) i trzyma go w cache przez 2 godziny, więc **nie trzeba niczego ustawiać**.

Własny root CA jest opcjonalny: przydaje się w środowisku testowym z atrapą Tpay albo gdy chcesz celowo przypiąć CA
do lokalnego pliku (wtedy po wymianie CA przez Tpay trzeba podmienić plik). Ustawia go administrator serwera stałą PHP w pliku `config/defines_custom.inc.php`
sklepu (PrestaShop wczytuje ten plik, jeśli istnieje):

```php
<?php
define('TPAY_JWS_ROOT_CA_FILE', '/etc/tpay/tpay-jws-root.pem');
```

- Wartość to bezwzględna ścieżka lokalnego pliku PEM z jednym lub kilkoma certyfikatami CA (bez kluczy prywatnych).
  Plik trzymaj poza katalogiem publicznym sklepu, z prawem zapisu tylko dla administratora serwera.
- Stała zastępuje CA Tpay pobierany z Tpay dla obu środowisk (produkcyjnego i sandbox); gdy jest ustawiona, CA nie
  jest pobierany.
- Tego ustawienia celowo **nie ma w panelu ani w bazie danych**: kto kontroluje root CA, może podpisywać fałszywe
  powiadomienia o płatności. Panel konfiguracji modułu pokazuje tylko ostrzeżenie, że stała jest ustawiona.
- Jeśli stała wskazuje plik, którego nie ma albo który nie jest certyfikatem PEM, moduł odrzuca wszystkie powiadomienia
  (nigdy nie wraca do CA Tpay pobieranego z Tpay) i zapisuje przyczynę w logach PrestaShop.
- Po zmianie stałej odczekaj minutę albo wyczyść cache sklepu: nieudana weryfikacja certyfikatu jest pamiętana przez 60 sekund.
- Ustawienie działa z biblioteką `tpay-openapi-php` 3.0 lub nowszą.

## DEVELOPER

### Wymagane
```
npm
composer
```

### Instalacja
Zainstaluj wszystkie zależności.

```
npm install
composer install
```

#### Generowanie zależności php
Przejdź do katalogu modułu, następnie wywołaj polecenie:
```
composer install # środowisko deweloperskie
composer build:prod # środowisko produkcyjne
```
#### Generowanie zależności js/ts
Przejdź do katalogu _dev w głównym katalogu modułu, wykonaj polecenie npm i aby wywołać instalacje zależności.

#### Generowanie css/js
Po instalacji należy wykonać polecenie:
```
npm run watch # środowisko deweloperskie z podglądem zmian
npm run build # środowisko produkcyjne, minifikacja plików
```

## Frontend

### Wymagania

- Lokalnie zainstalowany Node.js w aktualnej wersji LTS

### Budowanie

1. Przejdź do folderu [_dev](_dev)
1. Zainstaluj zależności

    ```shell
    npm i
    ```

1. Zbuduj projekt - output zostanie automatycznie skopiowany do katalogu [views/js](views/js)

    ```shell
    npm run build
    ```

## Lista zmian
### [Changelog](CHANGELOG.MD)
