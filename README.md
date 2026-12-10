# ArchiMeuble — Backend

API du site d'[ArchiMeuble](https://www.archimeuble.com), menuisier à Lille qui fabrique des meubles sur mesure
(bibliothèques, dressings, buffets…). Le site lui-même est dans le dépôt **`front`** (Next.js), qui appelle cette API.

Ce backend fait tout ce qui doit être sûr ou durable :

- le **prix** des meubles (le frontend ne fait qu'afficher) ;
- la **génération** du modèle 3D (GLB) et du plan de découpe (DXF) de chaque meuble, par un script Python ;
- les **demandes de devis**, les **devis** PDF, les **commandes**, les **paiements** Stripe et les **factures** ;
- les **e-mails** (Resend), les **rendez-vous** (Calendly), les **comptes** clients et administrateurs ;
- les contenus gérés dans l'administration : modèles, catalogue, échantillons, poignées, réalisations, avis, conseils.

## Sommaire

- [Reprendre le projet](#reprendre-le-projet)
- [Stack](#stack)
- [Démarrage rapide](#démarrage-rapide)
- [Variables d'environnement](#variables-denvironnement)
- [Organisation du code](#organisation-du-code)
- [Routes de l'API](#routes-de-lapi)
- [Prix des meubles](#prix-des-meubles)
- [Génération 3D et format des prompts](#génération-3d-et-format-des-prompts)
- [Base de données](#base-de-données)
- [Règles de code et CI](#règles-de-code-et-ci)
- [Tests](#tests)
- [Déploiement](#déploiement)
- [Sauvegardes](#sauvegardes)
- [Premier administrateur](#premier-administrateur)
- [Dépannage](#dépannage)
- [Services externes](#services-externes)

## Reprendre le projet

1. Lire d'abord le `README.md` du dépôt `front` : vue d'ensemble des deux dépôts, installation, accès à se faire
   transmettre, points ouverts.
2. Puis ce fichier, et surtout [Règles de code et CI](#règles-de-code-et-ci) : **aucun commentaire n'est permis dans
   le PHP** et chaque fichier fait **150 lignes au plus**. La CI refuse tout le reste.
3. Le parcours devis → commande → paiement est décrit dans `front/PARCOURS_DEVIS.md`.

## Stack

- PHP 8.2 sans framework, architecture par domaine (`src/Domain/<Domaine>/`), autoload PSR-4
- PostgreSQL 16, schéma géré par des migrations versionnées
- Python 3 pour la génération 3D (`python/procedure_real.py`)
- Docker en local et en production (Railway)
- PHPUnit, PHPStan, PHP-CS-Fixer

## Démarrage rapide

Le dépôt `front` doit être à côté de celui-ci (`../front`) : le conteneur écrit les modèles 3D générés dans
`../front/public/models`.

```bash
cp .env.example .env
docker compose up -d
curl http://localhost:8000/health
```

`docker compose up` lance PostgreSQL, le backend (qui installe ses dépendances Composer, applique les migrations et
sert l'API sur le port 8000) et Adminer (http://localhost:8080, pour parcourir la base).

Le code est monté dans le conteneur : une modification PHP est prise en compte tout de suite. Une modification du
Python demande de redémarrer le conteneur (`docker compose restart backend`).

> **Attention :** le backend lit `.env`. S'il contient une vraie clé Resend, les e-mails partent vraiment, même en
> local ; avec de vraies clés Stripe, les appels à Stripe sont réels. Laissez `RESEND_API_KEY` vide pour travailler :
> les e-mails sont alors « simulés » et visibles dans le journal `email_log`.

### Sans Docker

```bash
composer install
cp .env.example .env   # faire pointer DATABASE_URL vers un PostgreSQL local
php bin/console migrate
php -S 127.0.0.1:8000 public/index.php
```

### Commandes

| Commande | |
|---|---|
| `php bin/console migrate` | Applique les migrations en attente |
| `php bin/console migrate:status` | Migrations appliquées et en attente |
| `php bin/console purge:personal-data [--dry-run]` | Supprime les données personnelles arrivées au bout de leur durée de conservation |
| `bin/create-clean-database.sh <ancienne URL> <nouvelle URL>` | Copie une base dans une base vide, puis la migre, sans toucher à l'ancienne |
| `docker logs -f archimeuble-backend` | Journal du serveur |

Dans Docker : `docker exec archimeuble-backend php bin/console migrate`.

## Variables d'environnement

`.env.example` les liste toutes, avec leur explication. Les essentielles :

| Variable | Rôle |
|---|---|
| `DATABASE_URL` | Connexion PostgreSQL (obligatoire) |
| `APP_ENV` | `production` en ligne (cookies `Secure`…), vide ou `local` en développement |
| `FRONTEND_URL` | Adresse du site : CORS, liens des e-mails, retours de Stripe |
| `BACKEND_URL` | Adresse publique de l'API (liens de téléchargement dans les e-mails) |
| `FRONT_PROXY_SECRET` | Secret partagé avec le frontend (même valeur sur Vercel), 32 caractères au moins : les limites anti-abus sont comptées par visiteur |
| `ADMIN_PATH` | Chemin secret de l'administration du site (même valeur que sur Vercel), pour les liens des e-mails envoyés à l'atelier |
| `ADMIN_EMAIL` | Adresse qui reçoit les notifications de l'atelier (demandes, devis acceptés, paiements) |
| `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` | Paiement sur la page Stripe Checkout ; le webhook doit recevoir `payment_intent.succeeded`, `payment_intent.payment_failed` et `charge.refunded` |
| `RESEND_API_KEY` | Envoi des e-mails ; vide = e-mails simulés |
| `CALENDLY_API_TOKEN`, `CALENDLY_PHONE_URL`, `CALENDLY_VISIO_URL`, `CALENDLY_WEBHOOK_SIGNING_KEY` | Rendez-vous ; sans clé de signature, le webhook Calendly est refusé |
| `CRISP_WEBSITE_ID` | Chat en ligne |
| `CRON_SECRET` | Jeton des tâches planifiées appelées en HTTP (rappels Calendly) |
| `BACKUP_API_KEY` | Clé des routes confidentielles : création d'administrateur, sauvegardes |
| `CORS_ALLOWED_ORIGINS`, `CORS_ALLOWED_ORIGIN_SUFFIXES` | Origines autorisées en plus de `localhost:3000` et `*.archimeuble.com` (`*.vercel.app` n'est pas autorisé : n'importe qui peut y déployer un site) |
| `PYTHON_PATH`, `PYTHON_TIMEOUT_SECONDS`, `PHP_CLI_SERVER_WORKERS` | Génération 3D ; plusieurs processus PHP pour qu'une génération ne bloque pas le site |
| `MODELS_DIR`, `UPLOADS_DIR`, `TEXTURES_DIR` | Dossiers de stockage (par défaut `/data` en production, `storage/` en local) |

## Organisation du code

```
back/
├── public/index.php            point d'entrée HTTP unique
├── bin/console                 commandes : migrate, migrate:status, purge:personal-data
├── src/
│   ├── App.php                 assemblage : réglages, base, routes, middlewares
│   ├── *RouteRegistry.php      branchement des routes de chaque domaine
│   ├── Config/                 lecture de l'environnement, réglages
│   ├── Http/                   noyau, routeur, requête / réponse, middlewares, gardes (admin, client)
│   ├── Db/                     connexion, migrateur, migrations/
│   ├── Lib/                    journal, horloge, validation
│   ├── Infrastructure/         Stripe, e-mails (Resend), PDF (devis, factures), limites anti-abus
│   └── Domain/<Domaine>/       un dossier par domaine métier : routes, services, dépôts (repositories)
├── legacy/                     deux anciens services encore utilisés par des passerelles : factures PDF
│                               (InvoiceService.php) et e-mails Calendly (calendly/EmailService.php)
├── python/                     génération 3D : procedure_real.py, lib/, textures/, pieces/ (DXF de secours)
├── backend/                    données d'exécution seulement : uploads/ et data/showrooms.json
├── storage/                    stockage local (modèles, fichiers envoyés, sessions, sauvegardes)
├── tests/
│   ├── Unit/                   tests des services
│   ├── Contract/               tests HTTP de bout en bout, avec leurs instantanés (__snapshots__/)
│   └── Support/                outillage des tests (serveur, base de test, client HTTP)
├── tools/                      vérification des règles de fichiers (FileRules.php)
├── docker-compose.yml          développement local : PostgreSQL, backend, Adminer
├── Dockerfile                  image de production
├── start.sh                    démarrage du conteneur : migrations, tâches planifiées, serveur
└── railway.toml                configuration Railway (contrôle de santé : /health)
```

Domaines (`src/Domain/`) : `Admin`, `Advice` (conseils), `Asset` (images), `Auth`, `Calendly`, `Cart`, `Catalogue`,
`Category`, `Config`, `Configuration` (meubles enregistrés, partage, génération), `ContactRequest`, `Customer`,
`Email`, `EmailTemplate`, `Facade`, `Handle` (poignées), `Invoice`, `Model`, `Notification`, `Order`, `Payment`,
`Pricing`, `Quote` (devis), `QuoteRequest` (demandes), `Realisation`, `Review`, `Sample`, `Shared`, `Showroom`,
`System`.

## Routes de l'API

Chaque route répond à deux adresses : `/backend/api/<nom>.php` (utilisée par le relais du frontend) et `/api/<nom>`.
Une route se déclare dans le fichier `*Routes.php` de son domaine, avec ses gardes (administrateur, client), puis se
branche dans un `src/*RouteRegistry.php` :

```php
$script = $routes->script('cart/index', [new CustomerGuard()]);
$script->get(null, function (Request $r, Session $s): Response { /* … */ });
```

Principaux groupes :

| Préfixe | Rôle |
|---|---|
| `health` | Contrôle de santé (Railway) |
| `pricing/estimate` | Prix d'un meuble à partir de sa configuration (`config_data`) |
| `generate` | Génère le GLB et le DXF d'un prompt (limité par visiteur) |
| `configurations/*` | Enregistrer, lister, partager une configuration ; `configurations/request` : demande de devis |
| `quote/*` | Page publique du devis (`/devis/<jeton>`) : lecture, PDF, acceptation, refus, modification |
| `orders/*`, `cart/*` | Commandes et ancien panier (compte client) |
| `stripe/*`, `payment-link/*` | Pages de paiement Stripe Checkout, webhook, liens de paiement |
| `customers/*`, `account/*` | Comptes clients |
| `samples/*`, `catalogue`, `facades/*`, `handle-models`, `models`, `categories`, `realisations`, `avis`, `advice` | Contenus publics |
| `calendly/*` | Rendez-vous et webhook Calendly |
| `admin/*`, `admin-users`, `pricing-config` | Administration (session administrateur obligatoire) |
| `system/*` | Routes confidentielles (clé `BACKUP_API_KEY`) : création d'administrateur, sauvegardes |

Les formes des réponses JSON sont figées par les tests de contrat (`tests/Contract/__snapshots__/`) : le frontend en
dépend.

## Prix des meubles

`src/Domain/Pricing/FurniturePriceCalculator.php` est **le seul calcul du prix** d'un meuble sur mesure. Il sert à
l'estimation affichée dans le configurateur et recalcule le prix à chaque enregistrement : le prix envoyé par le
navigateur est ignoré.

- Le prix est la somme de postes : atelier (forfait), panneaux (surface × prix au m² de la matière), portes et
  tiroirs, quincaillerie et options, et la pose si le client la choisit.
- Les tarifs sont dans la table `pricing_config`, modifiable dans l'administration (« Prix & livraison »). Les valeurs
  par défaut sont dans `FurniturePricingGrid::DEFAULTS`. Les prix au m² des matières et des couleurs sont dans
  `material_prices` et `sample_colors`.
- Le configurateur affiche une **fourchette** : prix ± écart type, chaque poste ayant son incertitude (catégorie
  `uncertainty` de la grille). Le prix est arrondi au pas de la grille (10 € par défaut).
- La **pose** (« Posé par un artisan », `config_data.features.installation`) est un pourcentage du prix du meuble,
  livraison non comprise (`installation.furniture.percent`, 10 % par défaut), arrondi comme le prix.
- La **livraison** est un frais à part, ajouté au panier ou au devis (`ShippingCalculator`).

Ajouter un tarif : une migration qui insère la ligne dans `pricing_config` (avec son unité : `eur`, `eur_m2`,
`percent`, `ratio`…), sa valeur par défaut dans `FurniturePricingGrid::DEFAULTS`, et le calcul qui la lit.

## Génération 3D et format des prompts

Un meuble est décrit par un **prompt**, par exemple `M1(1000,400,2000)EbFSV[33,33,34](,T,H2(,D))`.
`python/procedure_real.py` le lit et produit le modèle 3D (GLB) et le plan de découpe (DXF) pour l'atelier.

| Début | Meuble |
|---|---|
| `M1(largeur,profondeur,hauteur)` | Meuble droit, cotes en mm |
| `M2(largeur,profondeur,petite hauteur,grande hauteur)` | Meuble sous mansarde |
| `M3(largeur,profondeur,petite hauteur,grande hauteur)` | Meuble sous escalier |

Suivent l'enveloppe (`E`), la planche du bas (`b`), le fond (`F`), le socle (`S` métal, `S2` ou `S2(h)` bois de `h` mm)
et les zones (`V` colonnes, `H` étagères, `T` tiroir, `P…` portes, `D` penderie…). **La table complète des codes est
dans le README du frontend** (section « Format des prompts »), qui construit et relit ces prompts.

Les cotes des portes coulissantes sont reprises à l'identique dans le Python (`COULISSANTE_*`), le frontend
(`slidingDoor.ts`) et le PHP (`SlidingDoor.php`) : les changer aux trois endroits.

## Base de données

PostgreSQL. Le schéma est créé et modifié **uniquement par des migrations** : `src/Db/migrations/NNNN_nom.sql`,
appliquées dans l'ordre par `php bin/console migrate` et notées dans la table `schema_migrations`. Le conteneur les
applique à chaque démarrage, en local comme en production.

- Ne jamais modifier une migration déjà déployée : en écrire une nouvelle, avec le numéro suivant.
- Une migration doit pouvoir passer sur une base qui a déjà des données (`ON CONFLICT DO NOTHING`, `IF NOT EXISTS`…).
- Les commentaires SQL (`--`) sont permis dans les migrations, et utiles : expliquer pourquoi la migration existe.

Principales tables :

| Domaine | Tables |
|---|---|
| Comptes | `customers`, `admins` |
| Meubles | `models`, `categories`, `configurations`, `configuration_shares` |
| Devis | `quote_requests`, `quote_request_events`, `quote_request_files`, `quotes` |
| Commandes et paiements | `orders`, `order_items`, `order_*_items`, `payment_links`, `invoices`, `invoice_counters`, `invoice_settings` |
| Ancien panier | `cart_items`, `cart_sample_items`, `cart_catalogue_items`, `facade_cart_items` |
| Prix | `pricing_config`, `material_prices`, `handle_models` |
| Catalogue et échantillons | `catalogue_items`, `catalogue_item_variations`, `sample_types`, `sample_colors`, `facades`, `facade_*` |
| Contenus | `realisations`, `realisation_images`, `avis`, `advice_articles`, `email_templates` |
| Suivi | `email_log`, `notifications`, `admin_notifications`, `calendly_appointments`, `rate_limits` |

`payment_installments`, `stripe_payment_intents` et quelques tables de l'ancien site ne sont plus écrites par le code.

```bash
# Local
docker compose exec postgres psql -U archimeuble -d archimeuble   # ou http://localhost:8080 (Adminer)

# Production
railway connect postgres
```

## Règles de code et CI

La CI (`.github/workflows/ci.yml`, sur chaque push et pull request vers `dev`, `staging`, `prod` et `main`) lance
`composer check` puis les tests de contrat, et construit l'image Docker. `composer check` enchaîne :

| Script | Vérifie |
|---|---|
| `composer phpstan` | Analyse statique |
| `composer cs:check` | Style (`composer cs:fix` corrige) |
| `composer rules` | Règles de fichiers (`tools/FileRules.php`), ci-dessous |
| `composer test` | Tests unitaires |

Règles de fichiers, pour tout fichier PHP de `src`, `tests`, `tools`, `public`, `bin` et `templates` :

- **aucun commentaire** (`//`, `#`, `/* */`, `/** */`) : le code doit se lire par ses noms ;
- **150 lignes au plus**, tests compris : découper en classes plus petites, ou ajouter un nouveau fichier de test ;
- `declare(strict_types=1);` en première instruction.

## Tests

| Commande | |
|---|---|
| `composer test` | Tests unitaires (`tests/Unit`) |
| `composer test:contract` | Tests de contrat : lancent un vrai serveur PHP sur une base de test et comparent les réponses à leurs instantanés |
| `composer test:all` | Les deux |

Les tests de contrat utilisent la base `TEST_DATABASE_URL` (par défaut `archimeuble_test` sur `127.0.0.1`), qu'ils
**vident et recréent** : ne jamais la faire pointer vers une vraie base. Dans le conteneur Docker :

```bash
docker exec -e TEST_DATABASE_URL=postgresql://archimeuble:archimeuble_dev@postgres:5432/archimeuble_test \
  archimeuble-backend composer test:contract
```

Pièges connus :

- Le serveur de test lit `.env` : avec de vraies clés, des e-mails et des appels Stripe partent pour de vrai, et des
  tests échouent. Lancer les tests sur une copie du dépôt sans `.env`, ou avec un `.env` sans clés.
- Les routes confidentielles (`system/*`) comptent leurs essais dans des fichiers de `/data` : après plusieurs
  lancements de suite, leurs tests reçoivent un 429 pendant une heure.
- Sous Windows, si Git convertit les fins de ligne en CRLF (`core.autocrlf true`), `cs:check` signale presque tous
  les fichiers et le faux Python des tests (`tests/Support/bin/fake-python`) ne s'exécute plus. Régler
  `git config --global core.autocrlf input` avant de cloner, ou lancer les vérifications sur une copie convertie en LF.

## Déploiement

Le backend est hébergé sur **Railway** :

- image construite depuis le `Dockerfile`, démarrée par `start.sh` ;
- base PostgreSQL fournie par Railway (`DATABASE_URL` injectée) ;
- volume persistant monté sur `/data` : fichiers envoyés, modèles générés, sessions, sauvegardes ;
- contrôle de santé : `GET /health` ;
- variables d'environnement à régler dans Railway (voir `.env.example`).

`start.sh` applique les migrations (et arrête le démarrage si l'une échoue), installe les tâches planifiées (sauvegarde
à 3 h, purge des données personnelles à 3 h 30) puis lance le serveur PHP.

Les branches suivent le même chemin que le frontend : branches personnelles → `dev` → `staging` → `prod`, par pull
request. La branche suivie par chaque environnement Railway se règle dans Railway. `main` est figée depuis le
30/10/2026.
Avant une mise en production qui touche aux deux dépôts, déployer le backend en premier.

## Sauvegardes

- Chaque nuit à 3 h, le conteneur fait un `pg_dump` dans `/data/backups/`
  (`database-backup-AAAA-MM-JJ_HH-MM-SS.sql`).
- `.github/workflows/daily-backup.yml` déclenche en plus une sauvegarde quotidienne des environnements DEV et STAGING
  par la route confidentielle ci-dessous (secrets GitHub `DEV_BACKEND_URL`, `STAGING_BACKEND_URL`, `BACKUP_API_KEY`).

Route confidentielle, jamais liée depuis l'administration, protégée par `BACKUP_API_KEY` (en-tête `X-Api-Key`) et
limitée à 10 requêtes par heure et par IP. Une restauration fait d'abord une sauvegarde de sécurité
(`*-pre-restore.sql`), puis s'exécute en une seule transaction et s'arrête à la première erreur.

| Méthode | Route | |
|---|---|---|
| GET | `/backend/api/system/db-maintenance` | Liste des sauvegardes |
| GET | `/backend/api/system/db-maintenance/download/[fichier]` | Télécharger une sauvegarde |
| POST | `/backend/api/system/db-maintenance/create` | Créer une sauvegarde |
| POST | `/backend/api/system/db-maintenance` | Restaurer une sauvegarde, corps JSON `{"filename": "..."}` |

## Premier administrateur

Il n'existe aucun compte administrateur par défaut. En local, le plus simple est le script du frontend :
`node scripts/set-admin-password.mjs` (dans `front/`). En production, par la route confidentielle (5 essais par heure
et par IP, mot de passe de 10 caractères au moins) :

```bash
curl -X POST "https://<adresse du backend>/backend/api/system/create-admin.php" \
  -H "X-Api-Key: $BACKUP_API_KEY" \
  -H 'Content-Type: application/json' \
  -d '{"email": "admin@archimeuble.com", "password": "une-longue-phrase-unique", "username": "admin"}'
```

## Dépannage

| Symptôme | Cause et remède |
|---|---|
| Le conteneur ne démarre pas | `docker logs archimeuble-backend` ; sinon `docker compose down`, `docker compose build --no-cache`, `docker compose up` |
| Le démarrage s'arrête sur les migrations | Une migration échoue : voir le journal et `php bin/console migrate:status` |
| L'API répond par une erreur PHP | Dépendances manquantes : `docker exec archimeuble-backend composer install` |
| Port 8000 déjà pris | Arrêter le programme qui l'occupe, ou changer le port publié dans `docker-compose.yml` |
| Une modification du Python n'est pas prise en compte | Redémarrer le conteneur |
| Ajouter une dépendance | PHP : `docker exec -it archimeuble-backend composer require <paquet>` ; Python : l'ajouter à `requirements.txt` puis `docker compose build --no-cache` |

## Services externes

| Service | Rôle |
|---|---|
| Stripe | Paiements (Checkout et webhook) |
| Resend | E-mails transactionnels |
| Calendly | Prise de rendez-vous |
| Crisp | Chat en ligne |
| Railway | Hébergement de l'API et de la base |
