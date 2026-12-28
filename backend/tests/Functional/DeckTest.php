<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class DeckTest extends ApiTestCase
{
    public function testImportAnalyseAndExport(): void
    {
        $this->loginAs($this->user('alice'));
        $id = self::at($this->call('POST', '/api/decks', ['name' => 'Delver', 'format' => 'modern'], 201), 'id');
        self::assertIsString($id);
        $report = $this->call('POST', "/api/decks/$id/import", ['text' => "4 Foudre (2X2)\n4 Delver of Secrets\n1 Black Lotus\n20 Forest\n3 Inconnue\n\nSideboard\n2 Counterspell"]);
        self::assertSame(31, self::at($report, 'added'));
        self::assertSame(['Inconnue'], self::at($report, 'unknown'));

        $this->call('POST', '/api/collection', ['printId' => $this->printId('Lightning Bolt'), 'quantity' => 3], 204);
        $deck = $this->call('GET', "/api/decks/$id");
        $messages = implode("\n", array_map(static fn (mixed $i): string => \is_array($i) && \is_string($i['message'] ?? null) ? $i['message'] : '', (array) self::at($deck, 'issues')));
        self::assertStringContainsString('29 actuellement', $messages);
        self::assertStringContainsString('Black Lotus', $messages);
        // 1 foudre + 4 delver + 1 lotus + 2 contresorts ; les terrains de base ne comptent pas.
        self::assertSame(8, self::at($deck, 'missing.count'));
        self::assertSame(1, self::at($deck, 'missing.cards.'.$this->cardId('Lightning Bolt')));

        $text = self::at($this->call('GET', "/api/decks/$id/export"), 'text');
        self::assertIsString($text);
        self::assertStringContainsString("Sideboard\n2 Counterspell", $text);
        $this->call('POST', "/api/decks/$id/import", ['text' => $text, 'replace' => true]);
        self::assertSame($text, self::at($this->call('GET', "/api/decks/$id/export"), 'text'));
    }

    public function testSetAndRemoveCard(): void
    {
        $this->loginAs($this->user('alice'));
        $id = self::at($this->call('POST', '/api/decks', ['name' => 'Test'], 201), 'id');
        self::assertIsString($id);
        $ring = $this->cardId('Sol Ring');
        self::assertSame(1, self::at($this->call('PUT', "/api/decks/$id/cards", ['cardId' => $ring, 'quantity' => 1, 'printId' => $this->printId('Sol Ring')]), 'cards.0.quantity'));
        $this->call('PUT', "/api/decks/$id/cards", ['cardId' => $ring, 'quantity' => 1, 'printId' => $this->printId('Forest')], 422);
        self::assertSame([], self::at($this->call('PUT', "/api/decks/$id/cards", ['cardId' => $ring, 'quantity' => 0]), 'cards'));
    }
}
