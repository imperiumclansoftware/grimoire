import { DeckEntry } from '../../core/models';

const played = (cards: readonly DeckEntry[]): DeckEntry[] => cards.filter((c) => c.board === 'main' || c.board === 'commander');
const isLand = (entry: DeckEntry): boolean => entry.card.typeLine.split(' // ')[0].includes('Land');

/** Nombre de sorts par coût : indices 0 à 6, puis 7 et plus. Les terrains sont exclus. */
export function manaCurve(cards: readonly DeckEntry[]): number[] {
  const curve = new Array<number>(8).fill(0);
  for (const entry of played(cards)) if (!isLand(entry)) curve[Math.min(7, Math.floor(entry.card.cmc))] += entry.quantity;
  return curve;
}

export function deckTotals(cards: readonly DeckEntry[]): { cards: number; lands: number; averageCost: number; price: number } {
  let count = 0;
  let lands = 0;
  let cost = 0;
  let price = 0;
  for (const entry of played(cards)) {
    count += entry.quantity;
    if (isLand(entry)) lands += entry.quantity;
    else cost += entry.card.cmc * entry.quantity;
  }
  for (const entry of cards) if (entry.board !== 'maybe') price += (entry.card.print.priceEur ?? entry.card.print.priceEurFoil ?? 0) * entry.quantity;
  const spells = count - lands;
  return { cards: count, lands, averageCost: spells ? cost / spells : 0, price };
}

/** Symboles de mana colorés dans les coûts, par couleur WUBRG (un symbole hybride compte pour ses deux couleurs). */
export function colorSymbols(cards: readonly DeckEntry[]): Record<string, number> {
  const counts: Record<string, number> = { W: 0, U: 0, B: 0, R: 0, G: 0 };
  for (const entry of played(cards))
    for (const symbol of entry.card.manaCost.match(/\{[^}]+\}/g) ?? [])
      for (const color of Object.keys(counts)) if (symbol.includes(color)) counts[color] += entry.quantity;
  return counts;
}
