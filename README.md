# Grimoire

Application web pour gérer une collection de cartes Magic: The Gathering, sur ordinateur et sur mobile (installable).

- **Cartes** : recherche en français et en anglais sur tout le catalogue papier, filtres, légalités, éditions et prix.
- **Scanner** : la caméra reconnaît la carte à son visuel ; la photo reste sur l'appareil.
- **Collection** : exemplaires par édition, langue, état et finition, rangements, import et export CSV (ManaBox, Moxfield, Archidekt, Deckbox, Dragon Shield).
- **Decks** : construction, conformité au format, courbe de mana, cartes manquantes et leur coût, import et export de listes.
- **Valeur** : total en euros et évolution, relevée une fois par jour.
- **Membres** : comptes créés par un administrateur ; collections et decks privés, partage en lecture au choix.

Symfony 8 (PHP 8.4), Angular 22 avec `ic-angular-uikit`, PostgreSQL 16.

## Installer

Il faut Docker et un reverse proxy HTTPS : les navigateurs refusent la caméra et la connexion sans HTTPS.

```bash
docker build -t grimoire .
cp docker/.env.example docker/.env          # adresse publique et port
docker compose -f docker/compose.yaml --env-file docker/.env up -d
docker compose -f docker/compose.yaml exec grimoire \
  php bin/console app:user:create vous@example.org "Votre nom" --admin
```

Aucun secret à fournir, ils sont générés au premier lancement. Le service `catalog` télécharge les cartes : la recherche fonctionne au bout de quelques minutes, le scan au bout d'une heure environ (1 Go de vignettes). Il repasse ensuite toutes les 12 heures. Suivre l'avancement : `docker compose -f docker/compose.yaml logs -f catalog`.

**À sauvegarder** : les volumes `database_data` et `grimoire_data`.

## Développer

```bash
docker compose up -d                        # PostgreSQL, port 5436
cd backend
composer install
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')" > .env.local
php bin/console doctrine:migrations:migrate -n
php bin/console app:user:create vous@example.org "Votre nom" --admin
php bin/console app:catalog:sync --no-scan -v   # sans --no-scan : calcule aussi les empreintes
php -S 127.0.0.1:8000 -t public public/index.php

cd ../frontend
npm ci
npx ng serve                                # http://localhost:4200, /api relayé vers :8000
```

Si Docker tourne sur une autre machine, indiquez son nom dans `DATABASE_URL` (`backend/.env.local` et `backend/.env.test.local`). Les tests utilisent la base `grimoire_test`, à créer une fois : `docker compose exec database createdb -U grimoire grimoire_test`.

Vérifications : voir `CLAUDE.md`. Décisions d'architecture : `docs/adr/`.

## Mentions

Grimoire est un contenu de fan non officiel, autorisé par la Politique des contenus de fans de Wizards of the Coast, qui ne l'approuve ni ne le sponsorise. Données et images : [Scryfall](https://scryfall.com). Cette politique exclut de faire payer l'accès.
