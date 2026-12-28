import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { CardSummary, Finish } from '../core/models';
import { CardImage } from './card-image';
import { CardName } from './card-name';

/** Vignette : image cliquable, nom, extension. Le contenu projeté porte prix et actions. */
@Component({
  selector: 'app-card-tile',
  imports: [RouterLink, CardImage, CardName],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a [routerLink]="['/cartes', card().id]" [queryParams]="{ print: card().print.id }">
      <app-card-image [print]="card().print" [alt]="card() | cardName" [lang]="lang()" [foil]="finish() !== 'nonfoil'" />
      @if (count()) {
        <span class="count num" [attr.aria-label]="count() + ' en collection'">{{ count() }}</span>
      }
      <span class="name">{{ card() | cardName }}</span>
    </a>
    <p class="meta" [title]="card().print.setName">{{ card().print.setCode.toUpperCase() }} · {{ card().print.number }}</p>
    <ng-content />
  `,
  styles: `
    :host { display: grid; gap: 2px; align-content: start; min-width: 0; }
    a { position: relative; display: block; color: inherit; text-decoration: none; border-radius: var(--ui-radius-md); }
    a:hover .name { text-decoration: underline; }
    .name { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; margin-top: var(--ui-space-2); font-size: var(--ui-font-size-sm); font-weight: 600; line-height: 1.3; }
    .meta { font-size: var(--ui-font-size-xs); color: var(--ui-color-text-muted); }
    .count {
      position: absolute; top: -6px; inset-inline-end: -6px; min-width: 1.6rem; padding: 0.15rem 0.4rem; text-align: center; font-size: var(--ui-font-size-sm); font-weight: 700;
      color: var(--ui-color-on-primary); background: var(--ui-color-primary); border: 2px solid var(--ui-color-bg); border-radius: var(--ui-radius-full);
    }
  `,
})
export class CardTile {
  readonly card = input.required<CardSummary>();
  readonly count = input<number>();
  readonly finish = input<Finish>('nonfoil');
  readonly lang = input<string>();
}
