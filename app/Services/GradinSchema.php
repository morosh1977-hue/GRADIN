<?php

namespace App\Services;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/*
 * Schéma MySQL de GRADIN.
 * Reprend l'ancien backend : tables créées si elles manquent,
 * matchs et prix insérés seulement quand ils sont absents.
 */
class GradinSchema
{
    private static bool $ready = false;

    /* Remet le drapeau (tests) pour forcer une nouvelle préparation. */
    public static function resetReadyFlag(): void
    {
        self::$ready = false;
    }

    /* Crée ce qui manque. Une seconde fois dans le même processus ne refait rien. */
    public static function ensure(): void
    {
        if (self::$ready) {
            return;
        }

        /* Clients : e-mail unique, jeton API pour le SPA. */
        DB::unprepared(
            'CREATE TABLE IF NOT EXISTS users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL,
                email_verified_at TIMESTAMP NULL DEFAULT NULL,
                password VARCHAR(255) NOT NULL,
                api_token VARCHAR(64) NULL DEFAULT NULL,
                remember_token VARCHAR(100) NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT NULL,
                updated_at TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY users_email_unique (email),
                UNIQUE KEY users_api_token_unique (api_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        /* Administrateurs : espace gestion séparé. */
        DB::unprepared(
            'CREATE TABLE IF NOT EXISTS admins (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL,
                password VARCHAR(255) NOT NULL,
                api_token VARCHAR(64) NULL DEFAULT NULL,
                remember_token VARCHAR(100) NULL DEFAULT NULL,
                created_at TIMESTAMP NULL DEFAULT NULL,
                updated_at TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY admins_email_unique (email),
                UNIQUE KEY admins_api_token_unique (api_token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        /* Matchs. seq garde l'ordre, id est la clé publique. */
        DB::unprepared(
            'CREATE TABLE IF NOT EXISTS matches (
                seq INT UNSIGNED NOT NULL AUTO_INCREMENT,
                id VARCHAR(80) NOT NULL,
                tag VARCHAR(80) NOT NULL,
                home VARCHAR(120) NOT NULL,
                away VARCHAR(120) NOT NULL,
                when_text VARCHAR(180) NOT NULL,
                place VARCHAR(180) NOT NULL,
                PRIMARY KEY (seq),
                UNIQUE KEY uniq_match_id (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        /* Billets. uniq_seat empêche de vendre deux fois la même place. */
        DB::unprepared(
            'CREATE TABLE IF NOT EXISTS reservations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                match_id VARCHAR(80) NOT NULL,
                stand_id VARCHAR(20) NOT NULL,
                sector VARCHAR(8) NOT NULL,
                block VARCHAR(8) NOT NULL,
                row_no VARCHAR(8) NOT NULL,
                col_no VARCHAR(8) NOT NULL,
                vip TINYINT(1) NOT NULL DEFAULT 0,
                code VARCHAR(20) NOT NULL,
                created_at VARCHAR(40) NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_seat (match_id, stand_id, sector, block, row_no, col_no),
                CONSTRAINT fk_reservation_match FOREIGN KEY (match_id) REFERENCES matches (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        /* Base vide : trois matchs de football. Le sport viendra par la valeur par défaut. */
        if ((int) DB::table('matches')->count() === 0) {
            $now = DB::table('matches');
            foreach ([
                ['derby', 'Derby', 'Wydad AC', 'Raja CA', 'Dimanche 13 décembre · 20:00', 'Stade Mohammed V · Casablanca'],
                ['fus', 'Botola', 'FAR Rabat', 'FUS Rabat', 'Samedi 19 décembre · 18:00', 'Stade Mohammed V · Casablanca'],
                ['berkane', 'Botola', 'RS Berkane', 'Maghreb de Fès', 'Dimanche 27 décembre · 16:00', 'Stade Mohammed V · Casablanca'],
            ] as $row) {
                $now->insert([
                    'id' => $row[0],
                    'tag' => $row[1],
                    'home' => $row[2],
                    'away' => $row[3],
                    'when_text' => $row[4],
                    'place' => $row[5],
                ]);
            }
        }

        /* Ancienne table sans colonne sport : on l'ajoute, football par défaut. */
        if (DB::select("SHOW COLUMNS FROM matches LIKE 'sport'") === []) {
            DB::unprepared("ALTER TABLE matches ADD COLUMN sport VARCHAR(20) NOT NULL DEFAULT 'football'");
        }

        /* Insère les affiches d'un sport seulement s'il n'en a encore aucune. */
        $seed = function (string $sport, array $rows): void {
            if ((int) DB::table('matches')->where('sport', $sport)->count() > 0) {
                return;
            }
            foreach ($rows as $row) {
                DB::table('matches')->insert([
                    'id' => $row[0],
                    'tag' => $row[1],
                    'home' => $row[2],
                    'away' => $row[3],
                    'when_text' => $row[4],
                    'place' => $row[5],
                    'sport' => $row[6],
                ]);
            }
        };
        $seed('basket', [
            ['sale-wydad', 'Nationale 1', 'AS Salé', 'Wydad AC', 'Samedi 12 décembre · 18:00', 'Salle Ibn Yassine · Rabat', 'basket'],
            ['fus-fes', 'Nationale 1', 'FUS Rabat', 'Maghreb de Fès', 'Dimanche 20 décembre · 16:30', 'Salle Ibn Yassine · Rabat', 'basket'],
            ['raja-far', 'Coupe', 'Raja CA', 'FAR Rabat', 'Vendredi 26 décembre · 20:00', 'Salle Ibn Yassine · Rabat', 'basket'],
        ]);
        $seed('tennis', [
            ['benchetrit-moundir', 'Challenger', 'Elliot Benchetrit', 'Adam Moundir', 'Samedi 6 décembre · 15:00', 'Court Central · Casablanca', 'tennis'],
            ['kabbaj-aouni', 'Circuit', 'Yasmine Kabbaj', 'Aya El Aouni', 'Dimanche 7 décembre · 12:00', 'Court Central · Casablanca', 'tennis'],
            ['qostal-ibbou', 'Circuit', 'Lina Qostal', 'Inès Ibbou', 'Lundi 8 décembre · 17:00', 'Court Central · Casablanca', 'tennis'],
        ]);
        $seed('ufc', [
            ['makhachev-tsarukyan', 'Main event', 'Islam Makhachev', 'Arman Tsarukyan', 'Samedi 13 décembre · 22:00', 'Octogone · Casablanca', 'ufc'],
            ['pereira-ankalaev', 'Co-main', 'Alex Pereira', 'Magomed Ankalaev', 'Samedi 13 décembre · 21:00', 'Octogone · Casablanca', 'ufc'],
            ['topuria-holloway', 'Fight Night', 'Ilia Topuria', 'Max Holloway', 'Samedi 13 décembre · 20:00', 'Octogone · Casablanca', 'ufc'],
        ]);

        /* Tarifs. La clé est le couple sport + tribune. */
        DB::unprepared(
            'CREATE TABLE IF NOT EXISTS prices (
                sport VARCHAR(20) NOT NULL,
                stand_id VARCHAR(20) NOT NULL,
                price INT UNSIGNED NOT NULL,
                PRIMARY KEY (sport, stand_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        /* Prix de départ, ignorés si la ligne existe déjà. */
        foreach (['football', 'basket', 'tennis', 'ufc'] as $sport) {
            foreach (['nord' => 100, 'sud' => 100, 'ouest' => 180, 'est' => 350, 'vip' => 900] as $standId => $price) {
                DB::table('prices')->insertOrIgnore([
                    'sport' => $sport,
                    'stand_id' => $standId,
                    'price' => $price,
                ]);
            }
        }
        /* Prix figé sur le billet. Absent des toutes premières bases. */
        if (DB::select("SHOW COLUMNS FROM reservations LIKE 'price'") === []) {
            DB::unprepared('ALTER TABLE reservations ADD COLUMN price INT UNSIGNED NULL');
        }

        /* Lien du billet au client connecté. */
        if (DB::select("SHOW COLUMNS FROM reservations LIKE 'user_id'") === []) {
            DB::unprepared('ALTER TABLE reservations ADD COLUMN user_id BIGINT UNSIGNED NULL, ADD KEY reservations_user_id_index (user_id)');
        }

        /* Admin de démonstration si la table est vide. */
        if ((int) DB::table('admins')->count() === 0) {
            Admin::query()->create([
                'name' => 'Administrateur GRADIN',
                'email' => 'admin@gradin.ma',
                'password' => 'Admin1234',
            ]);
        }

        self::$ready = true;
    }
}
