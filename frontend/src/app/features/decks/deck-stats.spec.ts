import { DeckEntry } from '../../core/models';
import { colorSymbols, deckTotals, manaCurve } from './deck-stats';

const entry = (quantity: number, board: string, typeLine: string, manaCost: string, cmc: number, priceEur: number | null, priceEurFoil: number | null = null): DeckEntry =>
  ({ quantity, board, card: { typeLine, manaCost, cmc, print: { priceEur, priceEurFoil } } }) as unknown as DeckEntry;

describe('statistiques de deck', () => {
  const cards = [
    entry(1, 'commander', 'Legendary Creature', '{G}{W}{U}{B}', 4, 20),
    entry(4, 'main', 'Instant', '{R}', 1, 2),
    entry(2, 'main', 'Sorcery', '{8}{R/G}{R}', 10, null, 3),
    entry(10, 'main', 'Basic Land — Mountain', '', 0, 0.1),
    entry(3, 'side', 'Instant', '{U}', 1, 1),
    entry(1, 'maybe', 'Artifact', '{0}', 0, 1000),
  ];

  it('exclut terrains et réserve de la courbe, et regroupe à partir de 7', () => {
    expect(manaCurve(cards)).toEqual([0, 4, 0, 0, 1, 0, 0, 2]);
  });

  it('compte la réserve dans le prix, pas les cartes envisagées', () => {
    const totals = deckTotals(cards);
    expect([totals.cards, totals.lands]).toEqual([17, 10]);
    expect(totals.averageCost).toBeCloseTo(28 / 7);
    expect(totals.price).toBeCloseTo(20 + 8 + 6 + 1 + 3);
  });

  it('compte un symbole hybride pour ses deux couleurs', () => {
    expect(colorSymbols(cards)).toEqual({ W: 1, U: 1, B: 1, R: 8, G: 3 });
  });
});
