# ADR 0003 : une ligne par impression, le français en colonnes

- Statut : accepté
- Date : 2026-12-16

## Contexte
Scryfall décrit chaque impression dans chaque langue comme une carte distincte, mais ne donne de prix que sur l'impression de référence, presque toujours anglaise : les prix des impressions françaises sont vides. Les membres cherchent pourtant en français, possèdent des cartes françaises et veulent en connaître la valeur.

## Décision
- `card` = la carte au sens des règles (`oracle_id`) ; `card_print` = extension + numéro de collection.
- La version française n'est pas une ligne à part : son nom et son image sont dans `fr_name`, `fr_image`, `fr_image_back` de la même impression. La langue d'un exemplaire est portée par `collection_item.lang`.
- Le prix affiché est celui de l'impression, quelle que soit la langue de l'exemplaire. Un prix inconnu reste `null` : il est affiché comme tel, compté à part, jamais estimé.
- Les images `placeholder` et `missing` de Scryfall sont ignorées : les premières portent un bandeau « Localized Image Not Available » en travers de l'illustration (10 306 versions françaises sur 60 624).
- Sources : exports Scryfall `default_cards` (cartes et prix, à chaque passage) et `all_cards` (français, une fois par semaine). Aucun appel à l'API Scryfall pendant l'utilisation ; seules les images viennent de leur CDN.

## Conséquences
- Recherche dans les deux langues et prix sur une seule ligne, sans jointure par langue.
- Le prix d'une carte française est celui de la version de référence : c'est une approximation, à garder en tête pour les cartes anciennes.
- Une autre langue demanderait de nouvelles colonnes ou une table de traductions.
