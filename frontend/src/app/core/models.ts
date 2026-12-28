export type Finish = 'nonfoil' | 'foil' | 'etched';
export type Board = 'commander' | 'main' | 'side' | 'maybe';
export type CardLang = 'fr' | 'en';

export interface CardPrint {
  readonly id: string;
  readonly setCode: string;
  readonly setName: string;
  readonly number: string;
  readonly rarity: string;
  readonly lang: string;
  readonly releasedAt: string;
  readonly finishes: readonly Finish[];
  readonly image: string | null;
  readonly imageBack: string | null;
  readonly frImage: string | null;
  readonly frImageBack: string | null;
  readonly priceEur: number | null;
  readonly priceEurFoil: number | null;
  readonly owned?: number;
}

export interface CardSummary {
  readonly id: string;
  readonly name: string;
  readonly frName: string | null;
  readonly manaCost: string;
  readonly cmc: number;
  readonly typeLine: string;
  readonly colors: string;
  readonly colorIdentity: string;
  readonly print: CardPrint;
  readonly owned?: number;
}

export interface CardDetail extends CardSummary {
  readonly text: string;
  readonly frText: string | null;
  readonly legalities: Readonly<Record<string, string>>;
  readonly prints: readonly CardPrint[];
}

export interface ScanCandidate extends CardSummary {
  readonly distance: number;
  readonly certain: boolean;
}

export interface Page<T> {
  readonly items: readonly T[];
  readonly total: number;
  readonly page: number;
  readonly pageSize: number;
}

export interface CardSet {
  readonly code: string;
  readonly name: string;
  readonly year: string;
}

export interface Lot {
  readonly printId: string;
  readonly quantity: number;
  readonly finish: Finish;
  readonly lang: string;
  readonly condition: string;
  readonly locationId: string | null;
}

export interface CollectionItem extends Omit<Lot, 'printId'> {
  readonly id: string;
  readonly card: CardSummary;
  readonly locationName: string | null;
  readonly unitPrice: number | null;
}

export interface CollectionPage extends Page<CollectionItem> {
  readonly cards: number;
  readonly value: number;
  readonly member?: string;
}

export interface StorageLocation {
  readonly id: string;
  readonly name: string;
  readonly kind: string;
  readonly cards: number;
}

export interface CollectionStats {
  readonly cards: number;
  readonly uniqueCards: number;
  readonly value: number;
  readonly unpriced: number;
  readonly colors: readonly { label: string; count: number }[];
  readonly rarities: readonly { label: string; count: number }[];
  readonly top: readonly { card: CardSummary; quantity: number; finish: Finish; unitPrice: number }[];
  readonly history: readonly { day: string; value: number; cards: number }[];
}

export interface ImportReport {
  readonly imported: number;
  readonly lots: number;
  readonly unknownCount: number;
  readonly unknown: readonly { line: number; name: string }[];
}

export interface DeckSummary {
  readonly id: string;
  readonly name: string;
  readonly format: string;
  readonly shared: boolean;
  readonly owner: string;
  readonly updatedAt: string;
  readonly cards: number;
  readonly colors: string;
  readonly cover: string | null;
}

export interface DeckEntry {
  readonly board: Board;
  readonly quantity: number;
  readonly printChosen: boolean;
  readonly owned: number;
  readonly card: CardSummary;
}

export interface DeckIssue {
  readonly level: 'error' | 'warning';
  readonly message: string;
  readonly cardId: string | null;
}

export interface Deck {
  readonly id: string;
  readonly name: string;
  readonly format: string;
  readonly description: string;
  readonly shared: boolean;
  readonly owner: string;
  readonly editable: boolean;
  readonly cards: readonly DeckEntry[];
  readonly issues: readonly DeckIssue[];
  readonly missing: {
    readonly count: number;
    readonly cost: number;
    readonly unpriced: number;
    readonly cards: Readonly<Record<string, number>>;
  };
}

export interface DeckInput {
  readonly name: string;
  readonly format: string;
  readonly description: string;
  readonly shared: boolean;
}

export interface Member {
  readonly id: string;
  readonly displayName: string;
}

export interface Account extends Member {
  readonly email: string;
  readonly admin: boolean;
}
