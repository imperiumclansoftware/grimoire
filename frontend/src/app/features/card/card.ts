import { httpResource } from '@angular/common/http';
import { DatePipe, Location } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, input, linkedSignal, signal } from '@angular/core';
import { UiAlert, UiBadge, UiButton, UiChart, UiChartData, UiIconButton } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { CollectionService } from '../../core/collection.service';
import { FORMATS, RARITIES, labelOf } from '../../core/labels';
import { latest } from '../../core/latest';
import { CardDetail, CardSummary } from '../../core/models';
import { CardImage } from '../../shared/card-image';
import { CardName } from '../../shared/card-name';
import { LotDialog } from '../../shared/lot-dialog';
import { Mana } from '../../shared/mana';
import { Price } from '../../shared/price';
import { DeckPicker } from './deck-picker';

@Component({
  selector: 'app-card',
  imports: [UiButton, UiIconButton, UiBadge, UiAlert, UiChart, CardImage, CardName, Mana, Price, DatePipe, LotDialog, DeckPicker],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (resource.error()) {
      <ui-alert tone="danger" [autoHide]="false">Cette carte est introuvable.</ui-alert>
    }
    @if (card(); as c) {
      <article class="page">
        <header class="title">
          <button type="button" uiIconButton icon="arrow-left" label="Retour" (click)="location.back()"></button>
          <div>
            <h1>{{ c | cardName }}</h1>
            @if (c.frName && c.frName !== c.name) {
              <p class="muted">{{ auth.cardLang() === 'fr' ? c.name : c.frName }}</p>
            }
          </div>
        </header>
        <div class="layout">
          <div class="visual">
            <app-card-image [print]="print()" [alt]="c | cardName" large eager [back]="showBack()" />
            @if (print().imageBack) {
              <button type="button" uiButton variant="outline" size="sm" icon="refresh-cw" (click)="showBack.set(!showBack())">{{ showBack() ? 'Voir le recto' : 'Voir le verso' }}</button>
            }
          </div>
          <div class="stack">
            <div class="row">
              <button type="button" uiButton icon="plus" (click)="adding.set(true)">Ajouter à la collection</button>
              <button type="button" uiButton variant="outline" icon="layers" (click)="picking.set(true)">Mettre dans un deck</button>
            </div>
            <section class="panel stack">
              <p class="row"><app-mana [text]="c.manaCost" /><strong>{{ c.typeLine }}</strong></p>
              <app-mana class="rules" [text]="rulesText()" />
            </section>
            <section class="panel stack">
              <h2>{{ print().setName }}</h2>
              <p class="muted small">{{ print().setCode.toUpperCase() }} n° {{ print().number }} · {{ rarity() }} · {{ print().releasedAt | date: 'longDate' }}</p>
              <dl class="prices num">
                <div><dt>Normale</dt><dd>{{ print().priceEur | price }}</dd></div>
                <div><dt>Foil</dt><dd>{{ print().priceEurFoil | price }}</dd></div>
                <div><dt>En collection</dt><dd>{{ print().owned ?? 0 }}</dd></div>
              </dl>
              @if (history().labels.length > 1) {
                <ui-chart type="line" [data]="history()" [height]="180" label="Évolution du prix" unit="€" />
              }
            </section>
            <section class="stack">
              <h2>Légalité</h2>
              <ul class="legal">
                @for (f of formats; track f.value) {
                  <li><span>{{ f.label }}</span><ui-badge [tone]="status(c, f.value).tone">{{ status(c, f.value).label }}</ui-badge></li>
                }
              </ul>
            </section>
          </div>
        </div>
        <section class="stack">
          <h2>{{ c.prints.length }} {{ c.prints.length > 1 ? 'éditions' : 'édition' }}</h2>
          <ul class="prints">
            @for (p of shownPrints(); track p.id) {
              <li>
                <button type="button" [attr.aria-pressed]="p.id === print().id" (click)="choose(p.id)">
                  <app-card-image [print]="p" [alt]="p.setName + ' n° ' + p.number" />
                  <span class="set">{{ p.setName }}</span>
                  <span class="muted num">{{ p.releasedAt.slice(0, 4) }} · {{ p.priceEur ?? p.priceEurFoil | price }}</span>
                  @if (p.owned) {
                    <span class="num">{{ p.owned }} en collection</span>
                  }
                </button>
              </li>
            }
          </ul>
          @if (c.prints.length > shownPrints().length) {
            <div><button type="button" uiButton variant="outline" (click)="allPrints.set(true)">Afficher les {{ c.prints.length }} éditions</button></div>
          }
        </section>
      </article>
      <app-lot-dialog [target]="adding() ? { card: current() } : null" (done)="adding.set(false)" />
      <app-deck-picker [card]="picking() ? current() : null" (done)="picking.set(false)" />
    }
  `,
  styles: `
    .title { display: flex; gap: var(--ui-space-2); align-items: start; }
    .layout { display: grid; gap: var(--ui-space-5); }
    .visual { display: grid; gap: var(--ui-space-3); justify-items: center; align-content: start; }
    .visual app-card-image { width: min(100%, 21rem); box-shadow: var(--ui-shadow-md); }
    .rules { line-height: 1.6; }
    .prices { display: flex; flex-wrap: wrap; gap: var(--ui-space-3) var(--ui-space-6); margin: 0; }
    dt { font-size: var(--ui-font-size-sm); color: var(--ui-color-text-muted); }
    dd { margin: 0; font-size: 1.3rem; font-weight: 600; }
    .legal { display: grid; gap: var(--ui-space-1) var(--ui-space-5); grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr)); padding: 0; margin: 0; list-style: none; }
    .legal li { display: flex; justify-content: space-between; align-items: center; padding: var(--ui-space-1) 0; }
    .prints { display: grid; gap: var(--ui-space-3); grid-template-columns: repeat(auto-fill, minmax(min(30%, 8rem), 1fr)); padding: 0; margin: 0; list-style: none; }
    .prints button { display: grid; gap: 2px; width: 100%; padding: var(--ui-space-2); text-align: start; font: inherit; font-size: var(--ui-font-size-xs); color: inherit; background: none; border: 2px solid transparent; border-radius: var(--ui-radius-lg); cursor: pointer; }
    .prints button:hover { background: var(--ui-color-hover); }
    .prints button[aria-pressed='true'] { border-color: var(--ui-color-primary-text); }
    .set { margin-top: var(--ui-space-1); font-weight: 600; }
    @media (min-width: 48rem) { .layout { grid-template-columns: minmax(14rem, 21rem) minmax(0, 1fr); } }
  `,
})
export class Card {
  protected readonly auth = inject(AuthService);
  protected readonly location = inject(Location);
  private readonly collection = inject(CollectionService);

  readonly id = input.required<string>();
  // eslint-disable-next-line @angular-eslint/no-input-rename -- nom du paramètre d'URL
  readonly printParam = input<string | undefined>(undefined, { alias: 'print' });

  protected readonly formats = FORMATS;
  protected readonly adding = signal(false);
  protected readonly picking = signal(false);
  protected readonly showBack = signal(false);
  protected readonly allPrints = signal(false);

  protected readonly resource = httpResource<CardDetail>(() => ({ url: `/api/cards/${encodeURIComponent(this.id())}`, params: { r: this.collection.revision() } }));
  protected readonly card = latest(this.resource);
  private readonly chosen = linkedSignal(() => this.printParam());

  protected readonly print = computed(() => {
    const card = this.card();
    if (!card) throw new Error('print() lu avant le chargement de la carte');
    return card.prints.find((p) => p.id === this.chosen()) ?? card.prints.find((p) => p.id === card.print.id) ?? card.print;
  });
  protected readonly current = computed<CardSummary>(() => ({ ...(this.card() as CardDetail), print: this.print() }));
  protected readonly shownPrints = computed(() => {
    const prints = this.card()?.prints ?? [];
    return this.allPrints() ? prints : prints.slice(0, 24);
  });
  protected readonly rulesText = computed(() => {
    const card = this.card();
    return (this.auth.cardLang() === 'fr' ? (card?.frText ?? card?.text) : card?.text) ?? '';
  });
  protected readonly rarity = computed(() => labelOf(RARITIES, this.print().rarity));

  private readonly historyResource = httpResource<{ items: { day: string; eur: number | null; eurFoil: number | null }[] }>(() =>
    this.card() ? `/api/prints/${encodeURIComponent(this.print().id)}/history` : undefined,
  );
  protected readonly history = computed<UiChartData>(() => {
    const items = this.historyResource.hasValue() ? this.historyResource.value().items : [];
    return {
      labels: items.map((i) => new Date(`${i.day}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })),
      series: [
        { name: 'Normale', values: items.map((i) => i.eur) },
        { name: 'Foil', values: items.map((i) => i.eurFoil) },
      ].filter((s) => s.values.some((v) => v !== null)),
    };
  });

  protected choose(id: string): void {
    this.chosen.set(id);
    this.showBack.set(false);
  }

  protected status(card: CardDetail, format: string): { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' } {
    switch (card.legalities[format]) {
      case 'legal':
        return { label: 'Légale', tone: 'success' };
      case 'restricted':
        return { label: 'Restreinte', tone: 'warning' };
      case 'banned':
        return { label: 'Bannie', tone: 'danger' };
      default:
        return { label: 'Non légale', tone: 'neutral' };
    }
  }
}
