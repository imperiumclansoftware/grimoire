# Grimoire

Gestion de cartes Magic: The Gathering, sur ordinateur et sur mobile (application installable) :

- **Cartes** : recherche en français et en anglais sur tout le catalogue papier, filtres, légalités, éditions et prix en euros.
- **Scanner** : la caméra reconnaît la carte à son visuel ; la photo reste sur l'appareil.
- **Collection** : édition, langue, état, finition, rangements, import et export CSV (ManaBox, Moxfield, Archidekt, Deckbox, Dragon Shield).
- **Decks** : règles du format, courbe de mana, cartes manquantes et leur coût.
- **Valeur** de la collection relevée chaque jour ; **plusieurs membres**, données privées, partage en lecture au choix.

Une seule image : interface Angular + API Symfony 8 (PHP 8.4, FrankenPHP). Base PostgreSQL 16 à côté. Sources : [github.com/imperiumclansoftware/grimoire](https://github.com/imperiumclansoftware/grimoire).

## Tags

| Tag | Contenu |
| --- | --- |
| `0.1.0`, `latest` | Première version |

## Installer avec Docker Compose

Il faut Docker et un reverse proxy HTTPS devant le port publié : les navigateurs refusent la caméra et la connexion sans HTTPS. **Aucun secret à fournir** : `APP_SECRET` et le mot de passe PostgreSQL sont générés au premier lancement.

1. Enregistrez ce fichier sous le nom `compose.yaml` dans un dossier `grimoire`, en remplaçant `https://grimoire.example.org` par votre adresse publique :

```yaml
name: grimoire

# PostgreSQL sans mot de passe à fournir : au premier lancement, le conteneur génère le mot de passe dans le volume
# partagé (lu par l'application, en lecture seule) ; à chaque démarrage il le réapplique au compte (socket local),
# si bien qu'une base déjà initialisée et un mot de passe changé ou perdu ne se contredisent jamais.
# POSTGRES_PASSWORD, si vous le fournissez, n'est utilisé que pour créer ce fichier (reprise d'une installation).
x-postgres: &postgres
  image: postgres:16-alpine
  restart: unless-stopped
  entrypoint:
    - /bin/sh
    - -c
    - |
      set -u
      f=/run/db-secret/password
      if [ ! -s "$$f" ]; then
        if [ -n "$${POSTGRES_PASSWORD:-}" ]; then printf '%s' "$$POSTGRES_PASSWORD" > "$$f.tmp"
        else head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$$f.tmp"; fi
        chmod 644 "$$f.tmp" && mv "$$f.tmp" "$$f"
      fi
      unset POSTGRES_PASSWORD
      export POSTGRES_PASSWORD_FILE="$$f"
      rm -f /tmp/password-applied
      docker-entrypoint.sh postgres & pid=$$!
      trap 'kill -INT "$$pid" 2>/dev/null' INT TERM
      (
        until pg_isready -q -h 127.0.0.1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB"; do sleep 1; done
        if printf 'ALTER ROLE :"u" PASSWORD :'"'"'p'"'"';\n' \
          | psql -q -v ON_ERROR_STOP=1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -v u="$$POSTGRES_USER" -v p="$$(cat "$$f")"; then
          touch /tmp/password-applied
        else
          echo 'PostgreSQL : impossible de réappliquer le mot de passe partagé.' >&2
        fi
      ) &
      wait "$$pid"; status=$$?
      if kill -0 "$$pid" 2>/dev/null; then wait "$$pid"; status=$$?; fi
      exit "$$status"
  healthcheck:
    # Prêt = serveur définitif en TCP (pas le serveur temporaire de l'initialisation) et mot de passe appliqué.
    test: ["CMD-SHELL", "pg_isready -q -h 127.0.0.1 -U \"$$POSTGRES_USER\" -d \"$$POSTGRES_DB\" && test -f /tmp/password-applied"]
    interval: 5s
    timeout: 5s
    retries: 30
    start_period: 60s

x-app: &app
  image: iemperor/grimoire:0.1.0
  restart: unless-stopped
  environment: &env
    # APP_SECRET et la connexion à la base sont générés au premier lancement dans /data/.env.prod.local.
    # Une valeur ajoutée ici est prioritaire.
    DATABASE_HOST: database
    DATABASE_PASSWORD_FILE: /run/grimoire-db/password
    DEFAULT_URI: https://grimoire.example.org
    TRUSTED_PROXIES: private_ranges
  volumes:
    - grimoire_data:/data
    - database_secret:/run/grimoire-db:ro

services:
  grimoire:
    <<: *app
    ports:
      - "127.0.0.1:8060:80"
    depends_on:
      database:
        condition: service_healthy

  # Cartes, prix, traductions et empreintes : deux passages par jour, presque sans effet si rien n'a changé.
  catalog:
    <<: *app
    init: true
    command: ["sh", "-c", "while :; do php bin/console app:catalog:sync --no-interaction || echo 'Mise à jour du catalogue en échec, nouvel essai dans 12 h.' >&2; sleep 43200; done"]
    healthcheck:
      disable: true
    depends_on:
      grimoire:
        condition: service_healthy

  database:
    <<: *postgres
    environment:
      POSTGRES_DB: grimoire
      POSTGRES_USER: grimoire
    volumes:
      - database_data:/var/lib/postgresql/data
      - database_secret:/run/db-secret

volumes:
  grimoire_data:
  database_data:
  database_secret:
```

2. Démarrez, puis lisez le code d'installation :

```bash
docker compose up -d
docker compose logs grimoire | grep INSTALLATION
```

3. Ouvrez votre adresse : la page d'installation demande ce code et crée le **premier administrateur**. Il ajoute ensuite les autres membres depuis l'administration. Le code change à chaque redémarrage tant qu'aucun compte n'existe, puis disparaît.

Le service `catalog` télécharge les cartes depuis Scryfall : la recherche fonctionne au bout de quelques minutes, le scan au bout d'une heure environ (1 Go de vignettes, une seule fois). Il repasse ensuite toutes les 12 heures. Avancement : `docker compose logs -f catalog`.

## Sauvegarde et mise à jour

- À sauvegarder : les volumes `database_data` (collections, decks) et `grimoire_data` (secret de l'application).
- Mise à jour : changez le tag de l'image, puis `docker compose up -d`. Les migrations de la base s'appliquent au démarrage.

## Mentions

Grimoire est un contenu de fan non officiel, autorisé par la Politique des contenus de fans de Wizards of the Coast, qui ne l'approuve ni ne le sponsorise. Données et images : [Scryfall](https://scryfall.com).
