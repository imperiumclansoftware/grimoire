# ADR 0004 : reconnaître les cartes par empreinte visuelle

- Statut : accepté
- Date : 2026-12-16

## Contexte
Le scan doit marcher sur un téléphone ordinaire, sans service externe et sans envoyer de photo. La lecture du nom (Tesseract dans le navigateur) a été essayée sur 56 cartes : 38 reconnues sur image nette, 27 sur image déformée, pour plusieurs mégaoctets de modèles à télécharger.

## Décision
- L'appareil calcule une empreinte de 512 bits : deux pHash de 256 bits (carte entière, illustration). Il en envoie 27, une par cadrage essayé autour du guide. **L'image ne quitte pas l'appareil.**
- Le serveur compare à `card_fingerprint` par distance de Hamming, dans PostgreSQL (`bit_count`) : 3 cadrages sur tout le catalogue, puis les 27 sur les 300 meilleurs.
- Une carte est annoncée reconnue jusqu'à 120 bits d'écart, ou jusqu'à 140 si la suivante est au moins 14 bits plus loin. Entre 90 et 140, l'application attend deux lectures identiques. Au-delà de 175, rien n'est proposé.
- Le calcul existe en deux exemplaires, `backend/src/Scan/Fingerprint.php` et `frontend/src/app/features/scan/fingerprint.ts`. Ils doivent rester identiques : une image de référence commune est vérifiée par les tests des deux côtés. Toute modification impose de vider `card_fingerprint` et de relancer `app:catalog:sync`.

## Mesures
Page réelle dans Chromium, caméra simulée, catalogue complet (110 406 empreintes), 70 scans français tirés au hasard.

| Déformation | Justes | Fausses | Sans réponse | Délai médian |
| --- | --- | --- | --- | --- |
| Normale : ±3°, décalage 1,5 %, perspective, éclairage inégal | 70 / 70 | 0 | 0 | 1,8 s |
| Forte : 1,6 fois plus | 63 / 70 | 0 | 7 | 3,2 s |

La ligne « normale » a été mesurée avec un seuil unique de 140 ; les distances n'y dépassaient pas 110, la règle actuelle donne donc le même résultat. Temps de réponse du serveur : 0,2 s. Ces chiffres viennent d'images de synthèse ; aucun essai n'a été fait avec un vrai téléphone, des reflets ou des pochettes.

## Conséquences
- L'empreinte distingue mal deux éditions à la même illustration : l'interface demande de vérifier l'édition.
- Indexer tout le catalogue télécharge environ 110 000 vignettes (1 Go, une heure). Ensuite, seules les nouveautés sont traitées ; l'opération reprend où elle s'était arrêtée.
- Les visuels de remplacement de Scryfall doivent rester hors de l'index : leur bandeau identique provoquait de fausses reconnaissances.
