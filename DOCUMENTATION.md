# GRADIN — documentation

GRADIN est un site de réservation de places pour des événements sportifs. L'utilisateur choisit un sport, un match, une tribune, un secteur, puis un siège. Il voit le billet et confirme. Il n'y a pas de vrai paiement : la confirmation enregistre seulement la place en base, avec son prix en dirhams.

L'interface, les animations et les adresses de l'API sont inchangées. Le serveur est une application Laravel. Les données restent dans MySQL, base `gradin`.

## 1. Lancer le site

MySQL doit tourner en local. Les identifiants sont dans `.env` (hôte `127.0.0.1`, port `3306`, base `gradin`).

Depuis le dossier du projet :

```bash
php artisan serve --host=127.0.0.1 --port=8765
```

Puis ouvrir http://127.0.0.1:8765.

Au premier appel de l'API, Laravel crée les tables si elles manquent, puis insère les matchs et les prix de départ. Les données déjà présentes ne sont pas écrasées.

Pour voir la base dans un SGBD (MySQL Workbench, phpMyAdmin, TablePlus, DBeaver), se connecter au même serveur et ouvrir la base **gradin**.

## 2. Fichiers

| Fichier | Rôle |
|---|---|
| `public/gradin.html` | Page unique. Le corps est vide : `app.js` y dessine l'écran. |
| `public/app.js` | Parcours, état, appels API, HTML de chaque écran. Les animations sont ici. |
| `public/styles.css` | Thème sombre et or, et la mise en page de chaque écran. |
| `public/assets/` | Photos aériennes et vues de tribunes, une série par sport. |
| `routes/web.php` | Sert la page d'accueil. |
| `routes/api.php` | Routes JSON : matchs, prix, billets. Le préfixe est `/api`. |
| `app/Http/Controllers/Api/` | Contrôleurs Laravel de ces routes. |
| `app/Models/SportMatch.php` | Modèle Eloquent de la table `matches`. |
| `app/Models/Reservation.php` | Modèle Eloquent de la table `reservations`. |
| `app/Services/GradinSchema.php` | Crée les tables et les données de départ si elles manquent. |
| `.env` | Hôte, port, nom de base, utilisateur et mot de passe MySQL. |

Chaque fonction de `public/app.js` a un commentaire juste au-dessus. Dans `public/styles.css`, chaque grand bloc (accueil, plan, sièges, billet, admin, tableau de bord) est commenté.

## 3. Parcours

L'écran affiché dépend de `state.screen`.

1. **sport** — quatre cartes : football, basket, tennis, UFC. Survoler une carte change la photo de droite.
2. **matches** — matchs de ce sport, avec le prix le plus bas (« dès … DH »). Deux liens : tableau de bord, gestion des matchs.
3. **stadium** — photo du lieu. Survoler une tribune n'allume que ses sièges, et une bulle donne le nom, les places restantes et le prix.
4. **flying** — zoom vers la tribune, environ 1,6 seconde, puis passage aux secteurs.
5. **sectors** — secteurs de la tribune, avec les places encore libres.
6. **seats** — 384 sièges (4 blocs × 8 rangs × 12 places). Un siège libre ouvre le billet. Un siège pris est inerte.
7. **view** — aperçu depuis le siège, ou depuis la loge VIP.
8. **done** — billet confirmé et code `GRD-xxxx`.

Depuis le billet, « Voir la loge » bascule sur la place VIP du même match. Le prix VIP est celui de la ligne `vip` du sport, pas celui de la tribune.

Le bouton retour recule d'un écran : sièges → secteur, secteur → plan, plan → matchs, matchs → sports.

## 4. État de la page

`state` dans `app.js` retient tout le parcours :

| Champ | Sens |
|---|---|
| `screen` | Écran courant. |
| `sport` | Sport choisi sur l'accueil. |
| `match` | Id du match ouvert. |
| `stand` | Tribune : `nord`, `est`, `sud` ou `ouest`. |
| `sector` | Secteur sur deux chiffres, par exemple `01`. |
| `seat` | Bloc, nom du bloc, rang et siège. |
| `vip` | Vrai si le billet en cours est la loge. |
| `booked` | Clés des places déjà vendues pour ce match. |
| `code` | Code du dernier billet confirmé. |
| `notice` | Message d'erreur ou de confirmation. |
| `draftId` | Match en cours d'édition dans l'admin. Vide pour une création. |
| `boardFocus` | `all`, ou l'id du match filtré sur le tableau de bord. |
| `ledger` | Tous les billets, pour les chiffres. `null` tant que le chargement n'est pas fini. |
| `prices` | Tarifs par sport. Cinq clés : `nord`, `est`, `sud`, `ouest`, `vip`. |

Une place est identifiée par la clé `tribune:secteur:bloc:rang:siège`.

## 5. Jauge

Un secteur fait toujours 384 places. Le nombre de secteurs dépend du lieu, choisi par `venueOf` selon le sport et le texte du stade.

| Lieu | Nord | Sud | Ouest | Honneur | Total |
|---|---:|---:|---:|---:|---:|
| Stade Mohammed V | 32 | 32 | 26 | 26 | 44 544 |
| Santiago Bernabéu (si le lieu contient « bernab ») | 58 | 58 | 50 | 50 | 82 944 |
| Salle Ibn Yassine (basket) | 8 | 8 | 6 | 6 | 10 752 |
| Court Central (tennis) | 4 | 4 | 3 | 3 | 5 376 |
| Octogone (UFC) | 8 | 8 | 8 | 8 | 12 288 |

Le plan des sièges ne dessine qu'un secteur à la fois. Les autres secteurs restent réservables : leur nombre de places libres est calculé à partir des billets déjà en base.

## 6. Prix

Les tarifs de départ, pour chaque sport :

| Tribune | Prix |
|---|---:|
| Nord | 100 DH |
| Sud | 100 DH |
| Ouest | 180 DH |
| Honneur (`est`) | 350 DH |
| Loge VIP | 900 DH |

L'admin du sport ouvert peut les changer. Le formulaire envoie `PUT /api/prices`. Les cartes de matchs affichent ensuite le nouveau minimum.

Quand un billet est confirmé, son prix est copié dans `reservations.price`. Un changement de tarif plus tard ne modifie pas le chiffre d'affaires déjà enregistré. Si un ancien billet n'a pas de prix, le tableau de bord reprend le tarif actuel du catalogue.

## 7. API

Toutes les réponses sont du JSON. Une erreur a la forme `{ "error": "message" }`.

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/api/matches` | Liste des matchs, dans l'ordre de création. |
| POST | `/api/matches` | Crée un match. L'id est fabriqué à partir des deux noms. |
| PUT | `/api/matches/{id}` | Modifie le match. L'id ne change pas. |
| DELETE | `/api/matches/{id}` | Supprime le match et ses billets. |
| GET | `/api/prices` | Tarifs des quatre sports. |
| PUT | `/api/prices` | Enregistre les cinq prix d'un sport. |
| GET | `/api/reservations` | Tous les billets, du plus récent au plus ancien. |
| GET | `/api/matches/{id}/reservations` | Places déjà prises de ce match. |
| POST | `/api/matches/{id}/reservations` | Vend une place. |

Un match renvoyé au navigateur a les champs `id`, `tag`, `home`, `away`, `when`, `place`, `sport`. En base, la date est dans la colonne `when_text` : `match_dict` la renomme `when`.

Création d'un match, corps envoyé :

```json
{
  "home": "Wydad AC",
  "away": "Raja CA",
  "when": "Dimanche 13 décembre · 20:00",
  "place": "Stade Mohammed V · Casablanca",
  "tag": "Derby",
  "sport": "football"
}
```

`home`, `away`, `when` et `place` sont obligatoires. Un sport hors de `football`, `basket`, `tennis`, `ufc` redevient `football`. Si `tag` est vide, le serveur met Botola, Nationale 1, Circuit ou Fight Night selon le sport.

Enregistrement des prix :

```json
{
  "sport": "football",
  "prices": { "nord": 100, "est": 350, "sud": 100, "ouest": 180, "vip": 900 }
}
```

Les cinq clés sont obligatoires. Un prix négatif est refusé.

Vente d'une place :

```json
{
  "standId": "nord",
  "sector": "01",
  "block": "A",
  "row": "3",
  "col": "5",
  "vip": false
}
```

Le serveur répond avec le billet, dont `code` et `price`. Si la même place existe déjà, la réponse est `409` et le message « Cette place vient d'être réservée. »

## 8. Base MySQL `gradin`

### `matches`

| Colonne | Rôle |
|---|---|
| `seq` | Numéro automatique. Sert uniquement à garder l'ordre d'affichage. |
| `id` | Clé publique, unique. Exemple : `derby`, `benchetrit-moundir`. |
| `tag` | Compétition affichée sur la carte. |
| `home`, `away` | Les deux équipes, ou les deux noms pour le tennis et l'UFC. |
| `when_text` | Date et heure, texte libre. |
| `place` | Lieu. Sert aussi à choisir la jauge si le texte contient « bernab ». |
| `sport` | `football`, `basket`, `tennis` ou `ufc`. |

### `reservations`

| Colonne | Rôle |
|---|---|
| `id` | Numéro du billet. |
| `match_id` | Match. Si le match est supprimé, ses billets le sont aussi. |
| `stand_id` | `nord`, `est`, `sud` ou `ouest`. |
| `sector`, `block`, `row_no`, `col_no` | Place exacte. |
| `vip` | `1` pour une loge, `0` sinon. |
| `code` | Code montré sur le billet, `GRD-` suivi de quatre chiffres. |
| `created_at` | Date UTC de la vente. |
| `price` | Prix en DH au moment de la vente. |

La contrainte `uniq_seat` porte sur `(match_id, stand_id, sector, block, row_no, col_no)`. Deux clients ne peuvent pas prendre la même chaise.

### `prices`

Clé primaire `(sport, stand_id)`. `stand_id` vaut `nord`, `sud`, `ouest`, `est` ou `vip`. `price` est un entier en DH.

## 9. Photos et zones

Chaque sport a une photo aérienne et quatre vues de tribune :

| Sport | Vue du ciel | Tribune |
|---|---|---|
| Football | `assets/stadium.jpg` | `assets/stand-nord.jpg`, et ouest, est, sud |
| Basket | `assets/arena.jpg` | `assets/arena-nord.jpg`, etc. |
| Tennis | `assets/court.jpg` | `assets/court-nord.jpg`, etc. |
| UFC | `assets/octagon.jpg` | `assets/octagon-nord.jpg`, etc. |

Sur le plan, chaque tribune est un bouton dont la forme (`clip-path`) suit les sièges de la photo. La forme dépend de la classe `venue-football`, `venue-basket`, `venue-tennis` ou `venue-ufc`. Le survol et le clic ne couvrent pas la pelouse, le parquet, la terre battue ni la cage.

Couleurs des tribunes, les mêmes sur toutes les photos : nord rouge, ouest vert, honneur or, sud terracotta.

Le `?v=` dans certaines adresses d'images force le navigateur à recharger une photo régénérée qui garde le même nom.

## 10. Admin et tableau de bord

L'admin n'a pas de mot de passe. Depuis la liste des matchs :

- **Gérer les matchs** change les prix du sport ouvert, crée un match, le modifie ou le supprime. La suppression demande une confirmation, parce que les billets du match partent avec.
- **Tableau de bord** lit tous les billets et calcule le chiffre d'affaires, les places restantes, le taux d'occupation et le panier moyen. Les puces en haut filtrent un match ou gardent tous les matchs. « Actualiser » relit la base.

Les barres distinguent les billets vendus (or) et les places déjà prises sur le plan.

## 11. Ce que le site ne fait pas

- Pas de paiement, pas de compte spectateur, pas de login admin.
- Pas de fichier Python et pas de base SQLite. MySQL est la seule base de GRADIN.
- Le code du billet est aléatoire. Il n'est pas garanti unique.
- Les textes de date sont saisis à la main. Ils ne sont pas calculés par un calendrier.
