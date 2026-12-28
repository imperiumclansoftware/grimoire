import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiIcon } from 'ic-angular-uikit';
import { DeckSummary, Member } from '../../core/models';
import { DeckTile } from '../decks/deck-tile';

@Component({
  selector: 'app-members',
  imports: [RouterLink, UiIcon, DeckTile],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <h1>Membres</h1>
      <section class="stack">
        <h2>Collections partagées</h2>
        @if (members.hasValue()) {
          <ul class="members">
            @for (m of members.value().items; track m.id) {
              <li><a class="panel" [routerLink]="['/membres', m.id]"><ui-icon name="library" size="1.3rem" />{{ m.displayName }}</a></li>
            } @empty {
              <li class="muted">Aucun membre ne partage sa collection. Vous pouvez partager la vôtre depuis la page <a routerLink="/compte">Compte</a>.</li>
            }
          </ul>
        }
      </section>
      <section class="stack">
        <h2>Decks partagés</h2>
        @if (decks.hasValue()) {
          <ul class="decks">
            @for (deck of decks.value().items; track deck.id) {
              <li><app-deck-tile [deck]="deck" showOwner /></li>
            } @empty {
              <li class="muted">Aucun deck partagé pour l’instant.</li>
            }
          </ul>
        }
      </section>
    </div>
  `,
  styles: `
    ul { display: grid; gap: var(--ui-space-3); grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr)); padding: 0; margin: 0; list-style: none; }
    .members a.panel { display: flex; align-items: center; gap: var(--ui-space-3); color: inherit; font-weight: 600; text-decoration: none; }
    .members a.panel:hover { border-color: var(--ui-color-primary-text); }
    li.muted { grid-column: 1 / -1; }
  `,
})
export class Members {
  protected readonly members = httpResource<{ items: Member[] }>(() => '/api/members');
  protected readonly decks = httpResource<{ items: DeckSummary[] }>(() => '/api/decks/shared');
}
