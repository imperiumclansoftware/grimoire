import { ChangeDetectionStrategy, Component, computed, inject, input, model } from '@angular/core';
import { UiSegment, UiSegmentedControl, UiSelect, UiSelectOption } from 'ic-angular-uikit';
import { CollectionService } from '../core/collection.service';
import { CONDITIONS, FINISHES, LANGS } from '../core/labels';
import { CardPrint, Finish, Lot } from '../core/models';
import { Price } from './price';
import { Stepper } from './stepper';

/** Saisie d'un lot : impression, quantité, finition, langue, état, rangement. */
@Component({
  selector: 'app-lot-form',
  imports: [UiSelect, UiSegmentedControl, UiSegment, Stepper, Price],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (prints().length > 1) {
      <ui-select label="Édition" [options]="printOptions()" [value]="lot().printId" (selectionChange)="choosePrint($event?.value)" />
    }
    <div class="row">
      <app-stepper label="exemplaires" [value]="lot().quantity" [min]="1" [max]="9999" (valueChange)="patch({ quantity: $event })" />
      @if (finishes().length > 1) {
        <ui-segmented-control ariaLabel="Finition" size="sm" [value]="lot().finish" (selectionChange)="setFinish($event)">
          @for (f of finishes(); track f) {
            <ui-segment [value]="f" [label]="finishNames[f]" />
          }
        </ui-segmented-control>
      } @else {
        <span class="muted small">{{ finishNames[lot().finish] }} uniquement</span>
      }
      <strong class="num">{{ unitPrice() | price }}</strong>
    </div>
    <div class="fields">
      <ui-select label="Langue" [options]="langs" [value]="lot().lang" (selectionChange)="patch({ lang: $event?.value ?? 'fr' })" />
      <ui-select label="État" [options]="conditions" [value]="lot().condition" (selectionChange)="patch({ condition: $event?.value ?? 'NM' })" />
      <ui-select label="Rangement" [options]="locationOptions()" [value]="lot().locationId ?? ''" (selectionChange)="patch({ locationId: $event?.value || null })" />
    </div>
  `,
  styles: `:host { display: grid; gap: var(--ui-space-4); }`,
})
export class LotForm {
  private readonly collection = inject(CollectionService);

  readonly prints = input.required<readonly CardPrint[]>();
  readonly lot = model.required<Lot>();

  protected readonly langs = LANGS;
  protected readonly conditions = CONDITIONS;
  protected readonly finishNames = FINISHES;

  private readonly print = computed(() => this.prints().find((p) => p.id === this.lot().printId));
  protected readonly finishes = computed<readonly Finish[]>(() => this.print()?.finishes ?? ['nonfoil']);
  protected readonly unitPrice = computed(() => (this.lot().finish === 'nonfoil' ? this.print()?.priceEur : this.print()?.priceEurFoil));
  protected readonly printOptions = computed<UiSelectOption<string>[]>(() =>
    this.prints().map((p) => ({ value: p.id, label: `${p.setName} (${p.setCode.toUpperCase()}) n° ${p.number} · ${p.releasedAt.slice(0, 4)}` })),
  );
  protected readonly locationOptions = computed<UiSelectOption<string>[]>(() => [
    { value: '', label: 'Non rangée' },
    ...(this.collection.locations()?.items ?? []).map((l) => ({ value: l.id, label: l.name })),
  ]);

  protected patch(change: Partial<Lot>): void {
    this.lot.update((lot) => ({ ...lot, ...change }));
  }

  protected setFinish(value: Finish | readonly Finish[]): void {
    if (typeof value === 'string') this.patch({ finish: value });
  }

  protected choosePrint(printId: string | undefined): void {
    const print = this.prints().find((p) => p.id === printId);
    if (print) this.patch({ printId: print.id, finish: print.finishes.includes(this.lot().finish) ? this.lot().finish : print.finishes[0] });
  }
}

/** Lot neuf pour une impression, avec les derniers réglages utilisés. */
export function newLot(print: CardPrint, last: Pick<Lot, 'lang' | 'condition' | 'locationId'>): Lot {
  return { printId: print.id, quantity: 1, finish: print.finishes[0] ?? 'nonfoil', ...last };
}
