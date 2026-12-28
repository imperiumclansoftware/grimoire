import { httpResource } from '@angular/common/http';
import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, input, linkedSignal, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { UiAlert, UiIconButton, UiPager, UiTextField } from 'ic-angular-uikit';
import { FINISHES } from '../../core/labels';
import { latest } from '../../core/latest';
import { CollectionPage } from '../../core/models';
import { CardTile } from '../../shared/card-tile';
import { ColorFilter } from '../../shared/color-filter';
import { Price } from '../../shared/price';

/** Collection d'un autre membre, en lecture seule. */
@Component({
  selector: 'app-member-collection',
  imports: [RouterLink, UiAlert, UiIconButton, UiPager, UiTextField, CardTile, ColorFilter, Price, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (resource.error()) {
      <ui-alert tone="danger" [autoHide]="false">Cette collection n’est pas partagée. <a routerLink="/membres">Revenir aux membres</a></ui-alert>
    }
    @if (page(); as p) {
      <div class="page">
        <header class="row">
          <a uiIconButton icon="arrow-left" label="Retour aux membres" routerLink="/membres"></a>
          <div><h1>Collection de {{ p.member }}</h1><p class="muted num">{{ p.cards | number }} cartes · {{ p.value | price }}</p></div>
        </header>
        <search class="stack">
          <ui-text-field ariaLabel="Chercher dans cette collection" type="search" placeholder="Chercher une carte" prefixIcon="search" clearable [value]="q()" (valueChange)="q.set($event)" />
          <app-color-filter [value]="colors()" (valueChange)="colors.set($event)" />
        </search>
        <ul class="card-grid">
          @for (item of p.items; track item.id) {
            <li>
              <app-card-tile [card]="item.card" [count]="item.quantity" [finish]="item.finish" [lang]="item.lang">
                <p class="small muted">{{ item.lang.toUpperCase() }} · {{ item.condition }}{{ item.finish === 'nonfoil' ? '' : ' · ' + finishNames[item.finish] }}</p>
                <strong class="num small">{{ item.unitPrice | price }}</strong>
              </app-card-tile>
            </li>
          } @empty {
            <li class="muted">Aucune carte.</li>
          }
        </ul>
        @if (p.total > p.pageSize) {
          <ui-pager mode="compact" [page]="p.page" [pageSize]="p.pageSize" [total]="p.total" (pageChange)="pageNumber.set($event)" />
        }
      </div>
    }
  `,
})
export class MemberCollection {
  readonly id = input.required<string>();
  protected readonly finishNames = FINISHES;
  protected readonly q = signal('');
  protected readonly colors = signal('');
  protected readonly pageNumber = linkedSignal({ source: () => this.q() + this.colors(), computation: () => 1 });
  protected readonly resource = httpResource<CollectionPage>(() => ({
    url: `/api/members/${encodeURIComponent(this.id())}/collection`,
    params: { q: this.q().trim(), colors: this.colors(), page: this.pageNumber() },
  }));
  protected readonly page = latest(this.resource);
}
