import { httpResource } from '@angular/common/http';
import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiButton, UiChart, UiChartData } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { CollectionService } from '../../core/collection.service';
import { COLORS, FINISHES, RARITIES, labelOf } from '../../core/labels';
import { latest } from '../../core/latest';
import { CollectionStats } from '../../core/models';
import { CardTile } from '../../shared/card-tile';
import { Price } from '../../shared/price';

@Component({
  selector: 'app-home',
  imports: [RouterLink, UiButton, UiChart, CardTile, Price, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page">
      <h1>Bonjour {{ auth.currentUser()?.displayName }}</h1>
      @if (stats(); as s) {
        @if (s.cards === 0) {
          <section class="empty">
            <h2>Votre collection est vide</h2>
            <p class="muted">Scannez vos cartes avec l’appareil photo, cherchez-les par nom, ou importez un fichier CSV (ManaBox, Moxfield, Deckbox…).</p>
            <div class="row">
              <a uiButton icon="scan-line" routerLink="/scan">Scanner des cartes</a>
              <a uiButton variant="outline" icon="search" routerLink="/cartes">Chercher une carte</a>
              <a uiButton variant="outline" icon="upload" routerLink="/collection">Importer un CSV</a>
            </div>
          </section>
        } @else {
          <section class="panel value" aria-label="Valeur de la collection">
            <div>
              <p class="muted">Valeur estimée</p>
              <p class="total num">{{ s.value | price }}</p>
              @if (trend(); as t) {
                <p class="num small" [class.up]="t.delta > 0" [class.down]="t.delta < 0">{{ t.delta > 0 ? '+' : '' }}{{ t.delta | price }} depuis le {{ t.since }}</p>
              }
              <p class="muted small num">{{ s.cards | number }} cartes, {{ s.uniqueCards | number }} différentes</p>
              @if (s.unpriced) {
                <p class="muted small num">{{ s.unpriced | number }} sans prix connu, non comptées</p>
              }
            </div>
            @if (s.history.length > 1) {
              <ui-chart type="area" [data]="history()" [height]="200" label="Évolution de la valeur" unit="€" [legend]="false" />
            } @else {
              <p class="muted small">La courbe apparaîtra demain : la valeur est relevée une fois par jour.</p>
            }
          </section>
          <section class="stack">
            <h2>Cartes les plus chères</h2>
            <ul class="card-grid top">
              @for (t of s.top; track $index) {
                <li>
                  <app-card-tile [card]="t.card" [finish]="t.finish"><strong class="num small">{{ t.unitPrice | price }}</strong></app-card-tile>
                </li>
              }
            </ul>
          </section>
          <div class="charts">
            <section class="panel stack"><h2>Par couleur</h2><ui-chart type="bar" horizontal showValues [data]="colors()" [height]="260" label="Cartes par couleur" [legend]="false" /></section>
            <section class="panel stack"><h2>Par rareté</h2><ui-chart type="bar" horizontal showValues [data]="rarities()" [height]="260" label="Cartes par rareté" [legend]="false" /></section>
          </div>
        }
      }
    </div>
  `,
  styles: `
    .value { display: grid; gap: var(--ui-space-5); align-items: center; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); }
    .total { font-family: var(--app-font-title); font-size: clamp(2.2rem, 1.8rem + 2vw, 3.2rem); font-weight: 600; line-height: 1.15; }
    .up { color: var(--ui-color-success-text); }
    .down { color: var(--ui-color-danger-text); }
    .charts { display: grid; gap: var(--ui-space-4); grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); }
    .empty .row { justify-content: center; }
  `,
})
export class Home {
  protected readonly auth = inject(AuthService);
  private readonly collection = inject(CollectionService);
  protected readonly finishNames = FINISHES;

  protected readonly stats = latest(httpResource<CollectionStats>(() => ({ url: '/api/collection/stats', params: { r: this.collection.revision() } })));

  protected readonly history = computed<UiChartData>(() => {
    const history = this.stats()?.history ?? [];
    return { labels: history.map((h) => shortDay(h.day)), series: [{ name: 'Valeur', values: history.map((h) => h.value) }] };
  });
  protected readonly trend = computed(() => {
    const history = this.stats()?.history ?? [];
    // Comparaison sur 30 jours au plus ; inclut les cartes ajoutées ou retirées entre-temps.
    const past = history.slice(-31);
    return past.length > 1 ? { delta: past[past.length - 1].value - past[0].value, since: shortDay(past[0].day) } : null;
  });
  protected readonly colors = computed(() => this.bars([...'WUBRGMCL'], (key) => COLORS[key], this.stats()?.colors));
  protected readonly rarities = computed(() => this.bars(RARITIES.map((r) => r.value), (key) => labelOf(RARITIES, key), this.stats()?.rarities));

  private bars(keys: readonly string[], label: (key: string) => string, data: readonly { label: string; count: number }[] = []): UiChartData {
    const counts = new Map(data.map((d) => [d.label, d.count]));
    return { labels: keys.map(label), series: [{ name: 'Cartes', values: keys.map((k) => counts.get(k) ?? 0) }] };
  }
}

function shortDay(day: string): string {
  return new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
}
