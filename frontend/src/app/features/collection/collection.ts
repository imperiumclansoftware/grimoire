import { httpResource } from '@angular/common/http';
import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, linkedSignal, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiButton, UiIconButton, UiPager, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { CollectionService } from '../../core/collection.service';
import { downloadBlob } from '../../core/download';
import { FINISHES, RARITIES, withAny } from '../../core/labels';
import { latest } from '../../core/latest';
import { CollectionItem, CollectionPage } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { CardTile } from '../../shared/card-tile';
import { ColorFilter } from '../../shared/color-filter';
import { LotDialog, LotTarget } from '../../shared/lot-dialog';
import { Price } from '../../shared/price';
import { ImportDialog } from './import-dialog';
import { LocationsDialog } from './locations-dialog';

@Component({
  selector: 'app-collection',
  imports: [RouterLink, UiButton, UiIconButton, UiPager, UiSelect, UiTextField, UiAlert, CardTile, ColorFilter, LotDialog, ImportDialog, LocationsDialog, Price, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <header class="page-head">
        <div>
          <h1>Collection</h1>
          @if (page(); as p) {
            <p class="muted num" role="status">{{ p.cards | number }} cartes · {{ p.value | price }}</p>
          }
        </div>
        <div class="row">
          <button type="button" uiButton variant="outline" size="sm" icon="archive" (click)="managing.set(true)">Rangements</button>
          <button type="button" uiButton variant="outline" size="sm" icon="upload" (click)="importing.set(true)">Importer</button>
          <button type="button" uiButton variant="outline" size="sm" icon="download" [loading]="exporting()" (click)="export()">Exporter</button>
        </div>
      </header>
      <search class="filters">
        <ui-text-field ariaLabel="Chercher dans la collection" type="search" placeholder="Chercher dans la collection" prefixIcon="search" clearable [value]="q()" (valueChange)="type($event)" />
        <ui-select ariaLabel="Rangement" [options]="locations()" [value]="location()" (selectionChange)="location.set($event?.value ?? '')" />
        <ui-select ariaLabel="Rareté" [options]="rarities" [value]="rarity()" (selectionChange)="rarity.set($event?.value ?? '')" />
        <ui-select ariaLabel="Finition" [options]="finishes" [value]="finish()" (selectionChange)="finish.set($event?.value ?? '')" />
        <ui-select ariaLabel="Trier par" [options]="sorts" [value]="sort()" (selectionChange)="sort.set($event?.value ?? 'name')" />
        <app-color-filter [value]="colors()" (valueChange)="colors.set($event)" />
      </search>
      @if (resource.error()) {
        <ui-alert tone="danger" [autoHide]="false">La collection n’a pas pu être chargée. Vérifiez votre connexion et rechargez la page.</ui-alert>
      }
      @if (page(); as p) {
        @if (p.total === 0) {
          <div class="empty">
            @if (filtered()) {
              <h2>Aucune carte ne correspond</h2>
              <button type="button" uiButton variant="outline" (click)="reset()">Retirer les filtres</button>
            } @else {
              <h2>Votre collection est vide</h2>
              <p class="muted">Ajoutez vos premières cartes en les scannant, ou importez un fichier CSV.</p>
              <a uiButton icon="scan-line" routerLink="/scan">Scanner des cartes</a>
            }
          </div>
        }
        <ul class="card-grid">
          @for (item of p.items; track item.id) {
            <li>
              <app-card-tile [card]="item.card" [count]="item.quantity" [finish]="item.finish" [lang]="item.lang">
                <p class="small muted">{{ item.lang.toUpperCase() }} · {{ item.condition }}{{ item.finish === 'nonfoil' ? '' : ' · ' + finishNames[item.finish] }}</p>
                @if (item.locationName) {
                  <p class="small muted">{{ item.locationName }}</p>
                }
                <div class="action">
                  <strong class="num small">{{ item.unitPrice | price }}</strong>
                  <button type="button" uiIconButton icon="pencil" size="sm" [tooltip]="false" [label]="'Modifier ' + item.card.name" (click)="edit(item)"></button>
                </div>
              </app-card-tile>
            </li>
          }
        </ul>
        @if (p.total > p.pageSize) {
          <ui-pager mode="compact" [page]="p.page" [pageSize]="p.pageSize" [total]="p.total" itemLabel="lots" itemLabelSingular="lot" (pageChange)="pageNumber.set($event)" />
        }
      }
    </div>
    <app-lot-dialog [target]="target()" (done)="target.set(null)" />
    <app-import-dialog [open]="importing()" (done)="importing.set(false)" />
    <app-locations-dialog [open]="managing()" (done)="managing.set(false)" />
  `,
  styles: `
    .filters { display: grid; gap: var(--ui-space-2); align-items: center; grid-template-columns: repeat(auto-fill, minmax(min(46%, 10rem), 1fr)); }
    .filters ui-text-field, .filters app-color-filter { grid-column: 1 / -1; }
    .action { display: flex; align-items: center; justify-content: space-between; }
    @media (min-width: 60rem) { .filters ui-text-field { grid-column: span 2; } }
  `,
})
export class Collection {
  private readonly service = inject(CollectionService);
  private readonly notifier = inject(Notifier);

  protected readonly finishNames = FINISHES;
  protected readonly rarities = withAny('Toutes raretés', RARITIES);
  protected readonly finishes: UiSelectOption<string>[] = [{ value: '', label: 'Toutes finitions' }, ...Object.entries(FINISHES).map(([value, label]) => ({ value, label }))];
  protected readonly sorts: UiSelectOption<string>[] = [
    { value: 'name', label: 'Nom' },
    { value: 'price', label: 'Prix décroissant' },
    { value: 'recent', label: 'Derniers ajouts' },
    { value: 'set', label: 'Extension' },
    { value: 'quantity', label: 'Quantité' },
  ];
  protected readonly locations = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: 'Tous rangements' },
    { value: 'none', label: 'Non rangées' },
    ...(this.service.locations()?.items ?? []).map((l) => ({ value: l.id, label: `${l.name} (${l.cards})` })),
  ]);

  protected readonly q = signal('');
  private readonly query = signal('');
  protected readonly location = signal('');
  protected readonly rarity = signal('');
  protected readonly finish = signal('');
  protected readonly colors = signal('');
  protected readonly sort = signal('name');
  private readonly filters = computed(() => ({ q: this.query(), location: this.location(), rarity: this.rarity(), finish: this.finish(), colors: this.colors(), sort: this.sort() }));
  protected readonly filtered = computed(() => Object.entries(this.filters()).some(([key, value]) => key !== 'sort' && value !== ''));
  /** Revient à la première page dès qu'un filtre change. */
  protected readonly pageNumber = linkedSignal({ source: this.filters, computation: () => 1 });

  protected readonly resource = httpResource<CollectionPage>(() => ({ url: '/api/collection', params: { ...this.filters(), page: this.pageNumber(), r: this.service.revision() } }));
  protected readonly page = latest(this.resource);

  protected readonly target = signal<LotTarget | null>(null);
  protected readonly importing = signal(false);
  protected readonly managing = signal(false);
  protected readonly exporting = signal(false);
  private timer?: ReturnType<typeof setTimeout>;

  protected type(value: string): void {
    this.q.set(value);
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.query.set(value.trim()), 250);
  }

  protected reset(): void {
    for (const filter of [this.q, this.query, this.location, this.rarity, this.finish, this.colors]) filter.set('');
  }

  protected edit(item: CollectionItem): void {
    this.target.set({ card: item.card, item });
  }

  protected export(): void {
    this.exporting.set(true);
    this.service.export().subscribe({
      next: (blob) => {
        this.exporting.set(false);
        downloadBlob(blob, 'grimoire-collection.csv');
      },
      error: (error: unknown) => {
        this.exporting.set(false);
        this.notifier.error(error);
      },
    });
  }
}
