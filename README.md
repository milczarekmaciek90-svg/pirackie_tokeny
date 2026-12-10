# Pirackie Tokeny

Aplikacja pogodowa napisana w Symfony.

## Stack

- PHP 8.2+
- Symfony 7.2
- Doctrine ORM 3 + SQLite (domyślnie `var/data.db`)
- Twig, CSS, JS

## Wymagania

- PHP >= 8.2 z rozszerzeniem `pdo_sqlite`
- Composer

## Uruchomienie

```bash
composer install
php bin/console doctrine:migrations:migrate
php bin/console app:weather:import
php -S 127.0.0.1:8000 -t public
```

Aplikacja dostępna pod adresem `http://127.0.0.1:8000`.

Lokalne nadpisanie konfiguracji (np. własne `DATABASE_URL` lub `APP_SECRET`) zapisuj w pliku `.env.local` (ignorowany przez Git).

Opcjonalne wygenerowanie nowych danych pogodowych przed importem:

```bash
php bin/console app:weather:generate
```

Utworzenie konta administratora (dostęp do `/admin`):

```bash
php bin/console app:user:create-admin admin@example.com haslo123
```
