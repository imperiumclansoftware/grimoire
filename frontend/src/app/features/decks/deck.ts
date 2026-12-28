import { httpResource } from '@angular/common/http';
import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, input, linkedSignal, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiChart, UiChartData, UiDialog, UiDialogFooter, UiIcon, UiIconButton, UiSegment, UiSegmentedControl, UiSelect, UiSwitch, UiTextField, UiTextarea } from 'ic-angular-uikit';
import { DeckService } from '../../core/deck.service';
import { BOARDS, DECK_FORMATS, labelOf, typeGroup } from '../../core/labels';
import { latest } from '../../core/latest';
import { Board, CardSummary, Deck, DeckEntry, DeckInput, Page } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { CardImage } from '../../shared/card-image';
import { CardName } from '../../shared/card-name';
import { Mana } from '../../shared/mana';
import { Price } from '../../shared/price';
import { Stepper } from '../../shared/stepper';
import { colorSymbols, deckTotals, manaCurve } from './deck-stats';

type View = 'list' | 'add' | 'analysis';

@Component({
  selector: 'app-deck',
  imports: [
    RouterLink, UiAlert, UiButton, UiChart, UiDialog, UiDialogFooter, UiIcon, UiIconButton, UiSegment, UiSegmentedControl, UiSelect, UiSwitch, UiTextField, UiTextarea,
    CardImage, CardName, Mana, Price, Stepper, DecimalPipe,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './deck.html',
  styleUrl: './deck.scss',
})
export class DeckPage {
  private readonly service = inject(DeckService);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);

  readonly id = input.required<string>();

  protected readonly resource = httpResource<Deck>(() => `/api/decks/${encodeURIComponent(this.id())}`);
  /** Remplacé par la réponse de chaque modification : pas de second aller-retour. */
  protected readonly deck = linkedSignal<Deck | undefined>(() => (this.resource.hasValue() ? this.resource.value() : undefined));

  protected readonly formats = DECK_FORMATS;
  protected readonly boardNames = BOARDS;
  protected readonly boardOptions = (Object.entries(BOARDS) as [Board, string][]).map(([value, label]) => ({ value, label }));
  protected readonly view = signal<View>('list');
  protected readonly busy = signal(false);

  // Ajout
  protected readonly query = signal('');
  protected readonly addBoard = signal<Board>('main');
  protected readonly ownedOnly = signal(false);
  protected readonly results = latest(
    httpResource<Page<CardSummary>>(() =>
      this.query().trim().length > 1 || this.ownedOnly()
        ? { url: '/api/cards', params: { q: this.query().trim(), ...(this.ownedOnly() ? { owned: true } : {}), ...(this.legalFilter() ? { format: this.legalFilter() } : {}) } }
        : undefined,
    ),
  );
  private readonly legalFilter = computed(() => {
    const format = this.deck()?.format ?? 'casual';
    return format === 'casual' ? '' : format;
  });

  // Réglages, import, export
  protected readonly settings = signal<DeckInput | null>(null);
  protected readonly importing = signal(false);
  protected readonly importText = signal('');
  protected readonly importReplace = signal(false);
  protected readonly unknown = signal<readonly string[]>([]);
  protected readonly exported = signal<string | null>(null);
  protected readonly deleting = signal(false);

  protected readonly format = computed(() => labelOf(DECK_FORMATS, this.deck()?.format ?? ''));
  protected readonly totals = computed(() => deckTotals(this.deck()?.cards ?? []));
  protected readonly curve = computed<UiChartData>(() => ({
    labels: ['0', '1', '2', '3', '4', '5', '6', '7+'],
    series: [{ name: 'Sorts', values: manaCurve(this.deck()?.cards ?? []) }],
  }));
  protected readonly symbols = computed(() => Object.entries(colorSymbols(this.deck()?.cards ?? [])).filter(([, n]) => n > 0));
  protected readonly flagged = computed(() => new Set((this.deck()?.issues ?? []).map((i) => i.cardId)));

  /** Sections affichées : zones, le deck principal étant découpé par type. */
  protected readonly sections = computed(() => {
    const groups = new Map<string, { title: string; entries: DeckEntry[]; count: number }>();
    const order: Record<Board, number> = { commander: 0, main: 1, side: 2, maybe: 3 };
    for (const entry of [...(this.deck()?.cards ?? [])].sort((a, b) => order[a.board] - order[b.board])) {
      const title = entry.board === 'main' ? typeGroup(entry.card.typeLine) : BOARDS[entry.board];
      const group = groups.get(title) ?? { title, entries: [], count: 0 };
      group.entries.push(entry);
      group.count += entry.quantity;
      groups.set(title, group);
    }
    return [...groups.values()];
  });

  protected setView(value: View | readonly View[]): void {
    if (typeof value === 'string') this.view.set(value);
  }

  protected setQuantity(entry: DeckEntry, quantity: number): void {
    this.save(entry.card.id, entry.board, quantity);
  }

  protected add(card: CardSummary): void {
    const present = this.deck()?.cards.find((e) => e.card.id === card.id && e.board === this.addBoard())?.quantity ?? 0;
    this.save(card.id, this.addBoard(), present + 1);
  }

  protected inDeck(card: CardSummary): number {
    return (this.deck()?.cards ?? []).filter((e) => e.card.id === card.id && e.board !== 'maybe').reduce((n, e) => n + e.quantity, 0);
  }

  /** Change de zone en gardant la quantité et l'impression choisie. */
  protected move(entry: DeckEntry, board: Board | undefined): void {
    if (!board || board === entry.board) return;
    const present = this.deck()?.cards.find((e) => e.card.id === entry.card.id && e.board === board)?.quantity ?? 0;
    this.busy.set(true);
    this.service.setCard(this.id(), entry.card.id, board, present + entry.quantity, entry.printChosen ? entry.card.print.id : null).subscribe({
      next: () => this.save(entry.card.id, entry.board, 0),
      error: (error: unknown) => this.fail(error),
    });
  }

  protected openSettings(deck: Deck): void {
    this.settings.set({ name: deck.name, format: deck.format, description: deck.description, shared: deck.shared });
  }

  protected patchSettings(change: Partial<DeckInput>): void {
    this.settings.update((s) => (s ? { ...s, ...change } : s));
  }

  protected saveSettings(): void {
    const settings = this.settings();
    if (!settings?.name.trim()) return;
    this.service.update(this.id(), { ...settings, name: settings.name.trim() }).subscribe({
      next: (deck) => {
        this.deck.set(deck);
        this.settings.set(null);
        this.notifier.success('Deck enregistré.');
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  protected importList(): void {
    this.busy.set(true);
    this.service.importList(this.id(), this.importText(), this.importReplace()).subscribe({
      next: ({ added, unknown }) => {
        this.busy.set(false);
        this.unknown.set(unknown);
        this.importing.set(unknown.length > 0);
        this.importText.set('');
        this.resource.reload();
        this.notifier.success(`${added} cartes ajoutées au deck.`);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  protected exportList(): void {
    this.service.exportList(this.id()).subscribe({ next: (text) => this.exported.set(text), error: (error: unknown) => this.fail(error) });
  }

  protected copy(text: string): void {
    navigator.clipboard.writeText(text).then(
      () => this.notifier.success('Liste copiée.'),
      () => this.notifier.error(null),
    );
  }

  protected duplicate(): void {
    this.service.duplicate(this.id()).subscribe({
      next: (id) => {
        this.notifier.success('Deck copié dans vos decks.');
        void this.router.navigate(['/decks', id]);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  protected remove(): void {
    this.service.remove(this.id()).subscribe({ next: () => void this.router.navigate(['/decks']), error: (error: unknown) => this.fail(error) });
  }

  private save(cardId: string, board: Board, quantity: number): void {
    this.busy.set(true);
    this.service.setCard(this.id(), cardId, board, quantity).subscribe({
      next: (deck) => {
        this.busy.set(false);
        this.deck.set(deck);
      },
      error: (error: unknown) => this.fail(error),
    });
  }

  private fail(error: unknown): void {
    this.busy.set(false);
    this.notifier.error(error);
  }
}
