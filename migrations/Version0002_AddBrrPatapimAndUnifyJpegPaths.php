<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version0002_AddBrrPatapimAndUnifyJpegPaths extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Brr Brr Patapim character and unify cosmetic character asset paths to .jpeg';
    }

    public function up(Schema $schema): void
    {
        $pathUpdates = [
            '/assets/characters/tung_sahur.png' => '/assets/characters/tung_sahur.jpeg',
            '/assets/characters/tralalero.png' => '/assets/characters/tralalero.jpeg',
            '/assets/characters/bombardiro.png' => '/assets/characters/bombardiro.jpeg',
            '/assets/characters/kapitan_token.png' => '/assets/characters/kapitan_token.jpeg',
        ];

        foreach ($pathUpdates as $oldPath => $newPath) {
            $this->addSql(
                'UPDATE przedmiot_kosmetyczny SET sciezka_zasobu = :newPath WHERE sciezka_zasobu = :oldPath',
                ['newPath' => $newPath, 'oldPath' => $oldPath],
            );
        }

        $this->addSql(
            "INSERT INTO przedmiot_kosmetyczny (nazwa, typ, rzadkosc, sciezka_zasobu, waga_losowania)
             SELECT 'Brr Brr Patapim', 'postac', 'rzadki', '/assets/characters/brr_patapim.jpeg', 20.0
             WHERE NOT EXISTS (
                 SELECT 1 FROM przedmiot_kosmetyczny WHERE sciezka_zasobu = '/assets/characters/brr_patapim.jpeg'
             )",
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "DELETE FROM przedmiot_kosmetyczny WHERE sciezka_zasobu = '/assets/characters/brr_patapim.jpeg'",
        );

        $pathRollbacks = [
            '/assets/characters/tung_sahur.jpeg' => '/assets/characters/tung_sahur.png',
            '/assets/characters/tralalero.jpeg' => '/assets/characters/tralalero.png',
            '/assets/characters/bombardiro.jpeg' => '/assets/characters/bombardiro.png',
            '/assets/characters/kapitan_token.jpeg' => '/assets/characters/kapitan_token.png',
        ];

        foreach ($pathRollbacks as $newPath => $oldPath) {
            $this->addSql(
                'UPDATE przedmiot_kosmetyczny SET sciezka_zasobu = :oldPath WHERE sciezka_zasobu = :newPath',
                ['oldPath' => $oldPath, 'newPath' => $newPath],
            );
        }
    }
}
