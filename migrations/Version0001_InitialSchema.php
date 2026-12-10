<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version0001_InitialSchema extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema and starter cosmetic items pool';
    }

    public function up(Schema $schema): void
    {
        $city = $schema->createTable('city');
        $city->addColumn('id', 'integer', ['autoincrement' => true]);
        $city->addColumn('name', 'string', ['length' => 120]);
        $city->addColumn('country', 'string', ['length' => 100]);
        $city->addColumn('latitude', 'float');
        $city->addColumn('longitude', 'float');
        $city->setPrimaryKey(['id']);
        $city->addUniqueIndex(['name', 'country'], 'uniq_city_name_country');

        $station = $schema->createTable('weather_station');
        $station->addColumn('id', 'integer', ['autoincrement' => true]);
        $station->addColumn('city_id', 'integer');
        $station->addColumn('code', 'string', ['length' => 64]);
        $station->addColumn('name', 'string', ['length' => 150]);
        $station->addColumn('active', 'boolean');
        $station->setPrimaryKey(['id']);
        $station->addUniqueIndex(['code'], 'UNIQ_3B061BFA77153098');
        $station->addIndex(['city_id'], 'IDX_3B061BFA8BAC62AF');
        $station->addForeignKeyConstraint('city', ['city_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_station_city');

        $forecast = $schema->createTable('forecast');
        $forecast->addColumn('id', 'integer', ['autoincrement' => true]);
        $forecast->addColumn('weather_station_id', 'integer');
        $forecast->addColumn('forecast_time', 'datetime_immutable');
        $forecast->addColumn('temperature', 'float');
        $forecast->addColumn('wind_speed', 'float');
        $forecast->addColumn('humidity', 'integer');
        $forecast->addColumn('pressure', 'integer');
        $forecast->addColumn('weather_state', 'string', ['length' => 64]);
        $forecast->setPrimaryKey(['id']);
        $forecast->addUniqueIndex(['weather_station_id', 'forecast_time'], 'uniq_forecast_station_time');
        $forecast->addIndex(['weather_station_id'], 'IDX_2A9C78449E475DA2');
        $forecast->addIndex(['forecast_time'], 'idx_forecast_time');
        $forecast->addForeignKeyConstraint('weather_station', ['weather_station_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_forecast_station');

        $user = $schema->createTable('uzytkownik');
        $user->addColumn('id', 'integer', ['autoincrement' => true]);
        $user->addColumn('email', 'string', ['length' => 180]);
        $user->addColumn('nazwa_uzytkownika', 'string', ['length' => 100]);
        $user->addColumn('haslo_hash', 'string', ['length' => 255]);
        $user->addColumn('role', 'json');
        $user->addColumn('saldo_tokenow', 'integer', ['default' => 0]);
        $user->addColumn('ostatni_bonus_dzienny', 'date_immutable', ['notnull' => false]);
        $user->addColumn('preferowany_jezyk', 'string', ['length' => 5, 'default' => 'pl']);
        $user->setPrimaryKey(['id']);
        $user->addUniqueIndex(['email'], 'UNIQ_9EF01856E7927C74');

        $cosmetic = $schema->createTable('przedmiot_kosmetyczny');
        $cosmetic->addColumn('id', 'integer', ['autoincrement' => true]);
        $cosmetic->addColumn('nazwa', 'string', ['length' => 150]);
        $cosmetic->addColumn('typ', 'string', ['length' => 30]);
        $cosmetic->addColumn('rzadkosc', 'string', ['length' => 30]);
        $cosmetic->addColumn('sciezka_zasobu', 'string', ['length' => 255]);
        $cosmetic->addColumn('waga_losowania', 'float');
        $cosmetic->setPrimaryKey(['id']);

        $inventory = $schema->createTable('ekwipunek');
        $inventory->addColumn('id', 'integer', ['autoincrement' => true]);
        $inventory->addColumn('uzytkownik_id', 'integer');
        $inventory->addColumn('przedmiot_id', 'integer');
        $inventory->addColumn('ilosc', 'integer', ['default' => 1]);
        $inventory->addColumn('czy_aktywny', 'boolean', ['default' => false]);
        $inventory->addColumn('zdobyto_dnia', 'datetime_immutable');
        $inventory->setPrimaryKey(['id']);
        $inventory->addUniqueIndex(['uzytkownik_id', 'przedmiot_id'], 'uniq_ekwipunek_uzytkownik_przedmiot');
        $inventory->addIndex(['uzytkownik_id'], 'IDX_5ED8ADE631D6FDE9');
        $inventory->addIndex(['przedmiot_id'], 'IDX_5ED8ADE6F94A6B90');
        $inventory->addForeignKeyConstraint('uzytkownik', ['uzytkownik_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_ekwipunek_uzytkownik');
        $inventory->addForeignKeyConstraint('przedmiot_kosmetyczny', ['przedmiot_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_ekwipunek_przedmiot');
    }

    public function postUp(Schema $schema): void
    {
        $items = [
            ['Tung Tung Tung Sahur', 'postac', 'pospolity', '/assets/characters/tung_sahur.png', 45.0],
            ['Motyw Pastelowe Chmury', 'motyw', 'pospolity', '/assets/themes/pastel_clouds.css', 45.0],
            ['Tralalero Tralala', 'postac', 'rzadki', '/assets/characters/tralalero.png', 25.0],
            ['Motyw Nocna Burza', 'motyw', 'rzadki', '/assets/themes/midnight_storm.css', 20.0],
            ['Bombardiro Crocodilo', 'postac', 'epicki', '/assets/characters/bombardiro.png', 10.0],
            ['Motyw Pirackie Złoto', 'motyw', 'epicki', '/assets/themes/pirate_gold.css', 8.0],
            ['Kapitan Piracki Token', 'postac', 'legendarny', '/assets/characters/kapitan_token.png', 2.0],
        ];

        foreach ($items as [$name, $type, $rarity, $path, $weight]) {
            $this->connection->insert('przedmiot_kosmetyczny', [
                'nazwa' => $name,
                'typ' => $type,
                'rzadkosc' => $rarity,
                'sciezka_zasobu' => $path,
                'waga_losowania' => $weight,
            ]);
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('ekwipunek');
        $schema->dropTable('przedmiot_kosmetyczny');
        $schema->dropTable('uzytkownik');
        $schema->dropTable('forecast');
        $schema->dropTable('weather_station');
        $schema->dropTable('city');
    }
}
