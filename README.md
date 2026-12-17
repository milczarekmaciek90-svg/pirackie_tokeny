# Pirackie Tokeny

Aplikacja pogodowa napisana w Symfony.

## Stack

- PHP 8.2+
- Symfony 7.2
- Doctrine ORM 3 + SQLite (domyślnie `var/data.db`)
- Twig, CSS, JS

## Wymagania

- PHP >= 8.2 z rozszerzeniem `pdo_sqlite`
- [Composer](https://getcomposer.org/download/) jako plik `composer.phar` w katalogu głównym projektu (po sklonowaniu pobierz go osobno).

## Uruchomienie

```bash
php composer.phar install
php composer.phar db:init
php -S 127.0.0.1:8000 -t public
```

Aplikacja dostępna pod adresem `http://127.0.0.1:8000`.

Lokalne nadpisanie konfiguracji (np. własne `DATABASE_URL` lub `APP_SECRET`) zapisuj w pliku `.env.local` (ignorowany przez Git).

`php composer.phar db:init` uruchamia migracje z pulą nagród i importuje miejscowości, stacje oraz prognozy na 7 dni od dziś.

Utworzenie konta administratora (dostęp do `/admin`):

```bash
php bin/console app:user:create-admin admin@example.com haslo123
```
