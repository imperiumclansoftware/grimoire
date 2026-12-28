<?php

declare(strict_types=1);

namespace App\Collection;

use App\Entity\CollectionItem;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** Écritures de la collection. Deux ajouts du même lot se cumulent, même simultanés (ON CONFLICT). */
final readonly class CollectionStore
{
    public function __construct(private Connection $db)
    {
    }

    /** @param list<Lot> $lots les rangements doivent appartenir à $ownerId (vérifié par l'appelant) */
    public function add(Uuid $ownerId, array $lots): void
    {
        // Regroupement préalable : ON CONFLICT refuse deux fois la même ligne dans un seul INSERT.
        $rows = [];
        foreach ($lots as $lot) {
            $key = implode('|', [$lot->printId, $lot->finish->value, $lot->lang, $lot->condition->value, $lot->locationId]);
            $rows[$key] ??= [
                'id' => (string) Uuid::v7(), 'print_id' => (string) $lot->printId, 'quantity' => 0, 'finish' => $lot->finish->value,
                'lang' => $lot->lang, 'condition' => $lot->condition->value, 'location_id' => null === $lot->locationId ? null : (string) $lot->locationId,
            ];
            $rows[$key]['quantity'] = min(CollectionItem::MAX_QUANTITY, $rows[$key]['quantity'] + $lot->quantity);
        }
        foreach (array_chunk(array_values($rows), 1000) as $chunk) {
            $this->db->executeStatement(
                'INSERT INTO collection_item AS t (id, owner_id, print_id, quantity, finish, lang, condition, location_id)
                 SELECT r.id, CAST(:owner AS uuid), r.print_id, r.quantity, r.finish, r.lang, r.condition, r.location_id
                 FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS r(id uuid, print_id uuid, quantity int, finish text, lang text, condition text, location_id uuid)
                 ON CONFLICT (owner_id, print_id, finish, lang, condition, location_id)
                 DO UPDATE SET quantity = LEAST(t.quantity + EXCLUDED.quantity, '.CollectionItem::MAX_QUANTITY.')',
                ['owner' => (string) $ownerId, 'rows' => json_encode($chunk, \JSON_THROW_ON_ERROR)],
            );
        }
    }

    /** Remplace un lot ; s'il devient identique à un autre, les deux fusionnent. */
    public function replace(CollectionItem $item, Lot $lot): void
    {
        $this->db->transactional(function () use ($item, $lot): void {
            $this->db->executeStatement('DELETE FROM collection_item WHERE id = ?', [(string) $item->getId()]);
            $this->add($item->getOwner()->getId(), [$lot]);
        });
    }

    /** Supprime un rangement : ses cartes restent dans la collection, sans rangement. */
    public function removeLocation(Uuid $ownerId, Uuid $locationId): void
    {
        $this->db->transactional(function () use ($ownerId, $locationId): void {
            $this->db->executeStatement(
                'WITH moved AS (DELETE FROM collection_item WHERE location_id = :location AND owner_id = :owner RETURNING *)
                 INSERT INTO collection_item AS t (id, owner_id, print_id, quantity, finish, lang, condition, location_id)
                 SELECT id, owner_id, print_id, quantity, finish, lang, condition, NULL FROM moved
                 ON CONFLICT (owner_id, print_id, finish, lang, condition, location_id)
                 DO UPDATE SET quantity = LEAST(t.quantity + EXCLUDED.quantity, '.CollectionItem::MAX_QUANTITY.')',
                ['location' => (string) $locationId, 'owner' => (string) $ownerId],
            );
            $this->db->executeStatement('DELETE FROM storage_location WHERE id = ? AND owner_id = ?', [(string) $locationId, (string) $ownerId]);
        });
    }
}
