import { ChangeDetectionStrategy, Component, booleanAttribute, computed, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { DECK_FORMATS, labelOf } from '../../core/labels';
import { DeckSummary } from '../../core/models';

@Component({
  selector: 'app-deck-tile',
  imports: [RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a [routerLink]="['/decks', deck().id]">
      <span class="art">@if (cover(); as url) {<img [src]="url" alt="" loading="lazy" />}</span>
      <span class="body">
        <strong>{{ deck().name }}</strong>
        <span class="row small muted num">
          {{ format() }} · {{ deck().cards }} cartes
          @for (c of deck().colors; track c) {<i [class]="'ms ms-cost ms-' + c.toLowerCase()" aria-hidden="true"></i>}
        </span>
        @if (showOwner()) {
          <span class="small muted">par {{ deck().owner }}</span>
        } @else if (deck().shared) {
          <span class="small muted">Partagé avec les membres</span>
        }
      </span>
    </a>
  `,
  styles: `
    a { display: block; overflow: hidden; height: 100%; color: inherit; text-decoration: none; background: var(--ui-color-surface); border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-lg); }
    a:hover { border-color: var(--ui-color-primary-text); }
    .art { display: block; height: 7.5rem; overflow: hidden; background: var(--ui-color-surface-raised); }
    img { display: block; width: 100%; height: 100%; object-fit: cover; }
    .body { display: grid; gap: var(--ui-space-1); padding: var(--ui-space-3) var(--ui-space-4) var(--ui-space-4); }
    strong { font-family: var(--app-font-title); font-size: 1.15rem; line-height: 1.25; }
    i { font-size: 0.75rem; }
  `,
})
export class DeckTile {
  readonly deck = input.required<DeckSummary>();
  readonly showOwner = input(false, { transform: booleanAttribute });
  protected readonly format = computed(() => labelOf(DECK_FORMATS, this.deck().format));
  /** Illustration seule, recadrée par Scryfall. */
  protected readonly cover = computed(() => this.deck().cover?.replace('/grid/', '/art/') ?? null);
}
