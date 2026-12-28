import { UiSelectOption } from 'ic-angular-uikit';
import { Board, Finish } from './models';

type Options = readonly UiSelectOption<string>[];

export const FORMATS: Options = [
  { value: 'commander', label: 'Commander' },
  { value: 'duel', label: 'Duel Commander' },
  { value: 'standard', label: 'Standard' },
  { value: 'pioneer', label: 'Pioneer' },
  { value: 'modern', label: 'Modern' },
  { value: 'legacy', label: 'Legacy' },
  { value: 'vintage', label: 'Vintage' },
  { value: 'pauper', label: 'Pauper' },
  { value: 'premodern', label: 'Premodern' },
];
export const DECK_FORMATS: Options = [{ value: 'casual', label: 'Libre (sans contrôle)' }, ...FORMATS];

export const RARITIES: Options = [
  { value: 'common', label: 'Commune' },
  { value: 'uncommon', label: 'Peu commune' },
  { value: 'rare', label: 'Rare' },
  { value: 'mythic', label: 'Mythique' },
];
export const CONDITIONS: Options = [
  { value: 'MT', label: 'Mint (MT)' },
  { value: 'NM', label: 'Near Mint (NM)' },
  { value: 'EX', label: 'Excellent (EX)' },
  { value: 'GD', label: 'Good (GD)' },
  { value: 'LP', label: 'Light Played (LP)' },
  { value: 'PL', label: 'Played (PL)' },
  { value: 'PO', label: 'Poor (PO)' },
];
export const LANGS: Options = [
  { value: 'fr', label: 'Français' },
  { value: 'en', label: 'Anglais' },
  { value: 'de', label: 'Allemand' },
  { value: 'es', label: 'Espagnol' },
  { value: 'it', label: 'Italien' },
  { value: 'pt', label: 'Portugais' },
  { value: 'ja', label: 'Japonais' },
  { value: 'ko', label: 'Coréen' },
  { value: 'ru', label: 'Russe' },
  { value: 'zhs', label: 'Chinois simplifié' },
  { value: 'zht', label: 'Chinois traditionnel' },
];
export const LOCATION_KINDS: Options = [
  { value: 'binder', label: 'Classeur' },
  { value: 'box', label: 'Boîte' },
  { value: 'deck', label: 'Deck monté' },
  { value: 'other', label: 'Autre' },
];
export const TYPES: Options = [
  { value: 'creature', label: 'Créature' },
  { value: 'instant', label: 'Éphémère' },
  { value: 'sorcery', label: 'Rituel' },
  { value: 'artifact', label: 'Artefact' },
  { value: 'enchantment', label: 'Enchantement' },
  { value: 'planeswalker', label: 'Planeswalker' },
  { value: 'battle', label: 'Bataille' },
  { value: 'land', label: 'Terrain' },
];
export const FINISHES: Readonly<Record<Finish, string>> = { nonfoil: 'Normale', foil: 'Foil', etched: 'Gravée' };
export const BOARDS: Readonly<Record<Board, string>> = { commander: 'Commandant', main: 'Deck', side: 'Réserve', maybe: 'À l’étude' };
export const COLORS: Readonly<Record<string, string>> = { W: 'Blanc', U: 'Bleu', B: 'Noir', R: 'Rouge', G: 'Vert', C: 'Incolore', M: 'Multicolore', L: 'Terrain' };

export const withAny = (label: string, options: Options): Options => [{ value: '', label }, ...options];
export const labelOf = (options: Options, value: string): string => options.find((o) => o.value === value)?.label ?? value;

/** Famille affichée dans un deck, d'après la face avant. */
export function typeGroup(typeLine: string): string {
  const front = typeLine.split(' // ')[0].toLowerCase();
  // Un terrain-créature se range avec les terrains, un artefact-créature avec les créatures.
  for (const key of ['land', 'creature', 'planeswalker', 'battle', 'instant', 'sorcery', 'artifact', 'enchantment']) {
    if (front.includes(key)) return labelOf(TYPES, key);
  }
  return 'Autre';
}
