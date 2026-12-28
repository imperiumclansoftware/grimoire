import { httpResource } from '@angular/common/http';
import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal } from '@angular/core';
import { Params, Router } from '@angular/router';
import { UiAlert, UiButton, UiIconButton, UiPager, UiSelect, UiSelectOption, UiSwitch, UiTextField } from 'ic-angular-uikit';
import { CollectionService } from '../../core/collection.service';
import { FORMATS, RARITIES, TYPES, withAny } from '../../core/labels';
import { latest } from '../../core/latest';
import { CardSet, CardSummary, Page } from '../../core/models';
import { CardTile } from '../../shared/card-tile';
import { ColorFilter } from '../../shared/color-filter';
import { LotDialog, LotTarget } from '../../shared/lot-dialog';
import { Price } from '../../shared/price';

const text = (v: string | undefined): string => v ?? '';

/** Les critères vivent dans l'URL : retour arrière, rechargement et partage de lien fonctionnent. */
@Component({
  selector: 'app-search',
  imports: [UiTextField, UiSelect, UiSwitch, UiButton, UiIconButton, UiPager, UiAlert, CardTile, ColorFilter, LotDialog, Price, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <h1>Cartes</h1>
      <search class="stack">
        <div class="bar">
          <ui-text-field ariaLabel="Nom de la carte, en français ou en anglais" type="search" placeholder="Nom en français ou en anglais" prefixIcon="search" size="lg" clearable [value]="draft()" (valueChange)="type($event)" />
          <button type="button" uiButton variant="outline" size="lg" icon="sliders-horizontal" [attr.aria-expanded]="showFilters()" (click)="showFilters.set(!showFilters())">
            Filtres{{ activeFilters() ? ' (' + activeFilters() + ')' : '' }}
          </button>
        </div>
        @if (showFilters()) {
          <div class="panel stack">
            <app-color-filter [value]="colors()" (valueChange)="set({ colors: $event })" />
            <div class="fields">
              <ui-select label="Type" [options]="types" [value]="type_()" (selectionChange)="set({ type: $event?.value })" />
              <ui-select label="Coût de mana" [options]="costs" [value]="cmc()" (selectionChange)="set({ cmc: $event?.value })" />
              <ui-select label="Rareté" [options]="rarities" [value]="rarity()" (selectionChange)="set({ rarity: $event?.value })" />
              <ui-select label="Légale en" [options]="formats" [value]="format()" (selectionChange)="set({ format: $event?.value })" />
              <ui-select label="Extension" [options]="sets()" [value]="set_()" (selectionChange)="set({ set: $event?.value })" />
              <ui-select label="Trier par" [options]="sorts" [value]="sort()" (selectionChange)="set({ sort: $event?.value })" />
              <ui-text-field label="Texte de la carte" [value]="rules()" (valueChange)="typeRules($event)" />
            </div>
            <div class="row">
              <ui-switch [checked]="owned() === 'true'" (changed)="set({ owned: $event || undefined })">Dans ma collection</ui-switch>
              <ui-switch [checked]="extras() === 'true'" (changed)="set({ extras: $event || undefined })">Jetons et emblèmes</ui-switch>
              <button type="button" uiButton variant="ghost" size="sm" (click)="reset()">Tout effacer</button>
            </div>
          </div>
        }
      </search>

      @if (resource.error()) {
        <ui-alert tone="danger" [autoHide]="false">La recherche a échoué. Vérifiez votre connexion, puis modifiez un critère pour réessayer.</ui-alert>
      }
      @if (page_(); as result) {
        <p class="muted small num" role="status">{{ result.total | number }} {{ result.total > 1 ? 'cartes' : 'carte' }}</p>
        <ul class="card-grid" [attr.aria-busy]="resource.isLoading()">
          @for (card of result.items; track card.id) {
            <li>
              <app-card-tile [card]="card" [count]="card.owned">
                <div class="action">
                  <span class="num small">{{ card.print.priceEur ?? card.print.priceEurFoil | price }}</span>
                  <button type="button" uiIconButton icon="plus" variant="secondary" size="sm" [tooltip]="false" [label]="'Ajouter à la collection : ' + card.name" (click)="target.set({ card })"></button>
                </div>
              </app-card-tile>
            </li>
          } @empty {
            <li class="empty none"><h2>Aucune carte trouvée</h2><p class="muted">Essayez un mot du nom seulement, ou retirez un filtre.</p></li>
          }
        </ul>
        @if (result.total > result.pageSize) {
          <ui-pager mode="compact" [page]="result.page" [pageSize]="result.pageSize" [total]="result.total" itemLabel="cartes" itemLabelSingular="carte" (pageChange)="goto($event)" />
        }
      }
    </div>
    <app-lot-dialog [target]="target()" (done)="target.set(null)" />
  `,
  styles: `
    .bar { display: flex; gap: var(--ui-space-2); align-items: start; }
    .bar ui-text-field { flex: 1; min-width: 0; }
    .action { display: flex; align-items: center; justify-content: space-between; }
    .none { grid-column: 1 / -1; }
    .card-grid[aria-busy='true'] { opacity: 0.6; transition: opacity 0.2s 0.15s; }
  `,
})
export class Search {
  private readonly router = inject(Router);
  private readonly collection = inject(CollectionService);

  // Liés aux paramètres d'URL par withComponentInputBinding().
  readonly q = input('', { transform: text });
  // eslint-disable-next-line @angular-eslint/no-input-rename -- nom du paramètre d'URL, déjà pris par une méthode
  readonly rules = input('', { alias: 'text', transform: text });
  // eslint-disable-next-line @angular-eslint/no-input-rename -- nom du paramètre d'URL, déjà pris par une méthode
  readonly type_ = input('', { alias: 'type', transform: text });
  readonly colors = input('', { transform: text });
  readonly cmc = input('', { transform: text });
  readonly rarity = input('', { transform: text });
  // eslint-disable-next-line @angular-eslint/no-input-rename -- nom du paramètre d'URL, déjà pris par une méthode
  readonly set_ = input('', { alias: 'set', transform: text });
  readonly format = input('', { transform: text });
  readonly owned = input('', { transform: text });
  readonly extras = input('', { transform: text });
  readonly sort = input('relevance', { transform: (v: string | undefined) => v ?? 'relevance' });
  readonly page = input('1', { transform: (v: string | undefined) => v ?? '1' });

  protected readonly types = withAny('Tous', TYPES);
  protected readonly rarities = withAny('Toutes', RARITIES);
  protected readonly formats = withAny('Tous formats', FORMATS);
  protected readonly costs = withAny('Tous', [0, 1, 2, 3, 4, 5, 6, 7].map((n) => ({ value: String(n), label: n === 7 ? '7 et plus' : String(n) })));
  protected readonly sorts: UiSelectOption<string>[] = [
    { value: 'relevance', label: 'Pertinence' },
    { value: 'name', label: 'Nom' },
    { value: 'cmc', label: 'Coût de mana' },
    { value: 'price', label: 'Prix décroissant' },
    { value: 'newest', label: 'Plus récentes' },
  ];

  protected readonly draft = signal('');
  protected readonly showFilters = signal(false);
  protected readonly target = signal<LotTarget | null>(null);
  private timer?: ReturnType<typeof setTimeout>;

  private readonly criteria = computed(() => {
    const all = {
      q: this.q(), text: this.rules(), type: this.type_(), colors: this.colors(), cmc: this.cmc(), rarity: this.rarity(), set: this.set_(),
      format: this.format(), owned: this.owned(), extras: this.extras(), sort: this.sort(), page: this.page(),
    };
    return Object.fromEntries(Object.entries(all).filter(([, v]) => v !== ''));
  });
  protected readonly activeFilters = computed(() => Object.keys(this.criteria()).filter((k) => !['q', 'sort', 'page'].includes(k)).length);

  protected readonly resource = httpResource<Page<CardSummary>>(() => ({ url: '/api/cards', params: { ...this.criteria(), r: this.collection.revision() } }));
  protected readonly page_ = latest(this.resource);

  private readonly setList = httpResource<{ items: CardSet[] }>(() => (this.showFilters() ? '/api/sets' : undefined));
  protected readonly sets = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: 'Toutes' },
    ...(this.setList.hasValue() ? this.setList.value().items : []).map((s) => ({ value: s.code, label: `${s.name} (${s.year})` })),
  ]);

  constructor() {
    effect(() => this.draft.set(this.q()));
  }

  protected type(value: string): void {
    this.draft.set(value);
    this.later({ q: value.trim() });
  }

  protected typeRules(value: string): void {
    this.later({ text: value.trim() });
  }

  protected set(change: Params): void {
    const params = { ...change, page: undefined };
    for (const key of Object.keys(params) as (keyof typeof params)[]) if (params[key] === '') params[key] = undefined;
    void this.router.navigate([], { queryParams: params, queryParamsHandling: 'merge', replaceUrl: true });
  }

  protected goto(page: number): void {
    void this.router.navigate([], { queryParams: { page }, queryParamsHandling: 'merge' });
  }

  protected reset(): void {
    void this.router.navigate([], { queryParams: { q: this.q() || undefined }, replaceUrl: true });
  }

  private later(change: Params): void {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.set(change), 250);
  }
}
