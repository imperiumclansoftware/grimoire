import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { UiButton, UiDialog, UiDialogFooter, UiSelect, UiTextField } from 'ic-angular-uikit';
import { DeckService } from '../../core/deck.service';
import { DECK_FORMATS } from '../../core/labels';
import { DeckSummary } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { DeckTile } from './deck-tile';

@Component({
  selector: 'app-decks',
  imports: [UiButton, UiDialog, UiDialogFooter, UiTextField, UiSelect, DeckTile],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <header class="page-head">
        <h1>Decks</h1>
        <button type="button" uiButton icon="plus" (click)="creating.set(true)">Nouveau deck</button>
      </header>
      @if (resource.hasValue()) {
        <ul class="decks">
          @for (deck of resource.value().items; track deck.id) {
            <li><app-deck-tile [deck]="deck" /></li>
          } @empty {
            <li class="empty"><h2>Aucun deck pour l’instant</h2><p class="muted">Créez un deck, puis ajoutez ses cartes une à une ou collez une liste.</p></li>
          }
        </ul>
      }
      @if (shared.hasValue() && shared.value().items.length) {
        <section class="stack">
          <h2>Partagés par les membres</h2>
          <ul class="decks">
            @for (deck of shared.value().items; track deck.id) {
              <li><app-deck-tile [deck]="deck" showOwner /></li>
            }
          </ul>
        </section>
      }
    </div>
    <ui-dialog size="sm" [title]="'Nouveau deck'" [open]="creating()" (closed)="creating.set(false)">
      <form id="new-deck" class="stack" (submit)="$event.preventDefault(); create()">
        <ui-text-field label="Nom" [value]="name()" [maxLength]="120" (valueChange)="name.set($event)" />
        <ui-select label="Format" [options]="formats" [value]="format()" (selectionChange)="format.set($event?.value ?? 'casual')" />
      </form>
      <div uiDialogFooter><button type="submit" form="new-deck" uiButton [disabled]="!valid()" [loading]="pending()">Créer le deck</button></div>
    </ui-dialog>
  `,
  styles: `
    .decks { display: grid; gap: var(--ui-space-4); grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr)); padding: 0; margin: 0; list-style: none; }
    .decks .empty { grid-column: 1 / -1; }
  `,
})
export class Decks {
  private readonly service = inject(DeckService);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);

  protected readonly formats = DECK_FORMATS;
  protected readonly resource = httpResource<{ items: DeckSummary[] }>(() => '/api/decks');
  protected readonly shared = httpResource<{ items: DeckSummary[] }>(() => '/api/decks/shared');
  protected readonly creating = signal(false);
  protected readonly pending = signal(false);
  protected readonly name = signal('');
  protected readonly format = signal('commander');
  protected readonly valid = computed(() => this.name().trim() !== '');

  protected create(): void {
    if (!this.valid()) return;
    this.pending.set(true);
    this.service.create({ name: this.name().trim(), format: this.format(), description: '', shared: false }).subscribe({
      next: (id) => void this.router.navigate(['/decks', id]),
      error: (error: unknown) => {
        this.pending.set(false);
        this.notifier.error(error);
      },
    });
  }
}
