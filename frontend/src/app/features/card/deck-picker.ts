import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, input, output, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiDialog, UiDialogFooter, UiSelect, UiSelectOption } from 'ic-angular-uikit';
import { DeckService } from '../../core/deck.service';
import { BOARDS } from '../../core/labels';
import { Board, CardSummary, Deck, DeckSummary } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { Stepper } from '../../shared/stepper';

/** Place une carte dans un deck, en s'ajoutant à ce qu'il contient déjà. */
@Component({
  selector: 'app-deck-picker',
  imports: [UiDialog, UiDialogFooter, UiButton, UiSelect, Stepper, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog size="sm" [title]="'Mettre dans un deck'" [open]="card() !== null" (closed)="done.emit()">
      @if (decks().length) {
        <div class="stack">
          <ui-select label="Deck" [options]="decks()" [value]="deckId()" (selectionChange)="deckId.set($event?.value ?? null)" />
          <ui-select label="Zone" [options]="boards" [value]="board()" (selectionChange)="board.set($event?.value ?? 'main')" />
          <app-stepper label="exemplaires" [value]="quantity()" [min]="1" [max]="99" (valueChange)="quantity.set($event)" />
        </div>
      } @else {
        <p>Vous n’avez pas encore de deck. <a routerLink="/decks">Créez-en un</a> d’abord.</p>
      }
      <div uiDialogFooter><button type="button" uiButton [disabled]="!deckId()" [loading]="pending()" (click)="save()">Ajouter au deck</button></div>
    </ui-dialog>
  `,
})
export class DeckPicker {
  private readonly service = inject(DeckService);
  private readonly notifier = inject(Notifier);

  readonly card = input<CardSummary | null>(null);
  readonly done = output();

  protected readonly boards = (Object.entries(BOARDS) as [Board, string][]).map(([value, label]) => ({ value, label }));
  protected readonly deckId = signal<string | null>(null);
  protected readonly board = signal<Board>('main');
  protected readonly quantity = signal(1);
  protected readonly pending = signal(false);

  private readonly list = httpResource<{ items: DeckSummary[] }>(() => (this.card() ? '/api/decks' : undefined));
  private readonly deck = httpResource<Deck>(() => (this.deckId() && this.card() ? `/api/decks/${encodeURIComponent(this.deckId() as string)}` : undefined));
  protected readonly decks = computed<UiSelectOption<string>[]>(() => (this.list.hasValue() ? this.list.value().items : []).map((d) => ({ value: d.id, label: d.name })));

  protected save(): void {
    const card = this.card();
    const id = this.deckId();
    if (!card || !id || !this.deck.hasValue()) return;
    const present = this.deck.value().cards.find((e) => e.card.id === card.id && e.board === this.board())?.quantity ?? 0;
    this.pending.set(true);
    this.service.setCard(id, card.id, this.board(), present + this.quantity(), card.print.id).subscribe({
      next: (deck) => {
        this.pending.set(false);
        this.notifier.success(`Ajouté à « ${deck.name} ».`);
        this.deckId.set(null);
        this.quantity.set(1);
        this.done.emit();
      },
      error: (error: unknown) => {
        this.pending.set(false);
        this.notifier.error(error);
      },
    });
  }
}
