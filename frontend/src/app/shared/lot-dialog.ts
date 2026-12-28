import { httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, effect, inject, input, output, signal, untracked } from '@angular/core';
import { UiButton, UiDialog, UiDialogFooter } from 'ic-angular-uikit';
import { CollectionService } from '../core/collection.service';
import { CardDetail, CardSummary, CollectionItem, Lot } from '../core/models';
import { Notifier } from '../core/notifier';
import { CardName } from './card-name';
import { LotForm, newLot } from './lot-form';

export interface LotTarget {
  readonly card: CardSummary;
  /** Lot existant à modifier ; absent pour un ajout. */
  readonly item?: CollectionItem;
}

/** Ajout ou modification d'un lot. Ouvert tant que `target` n'est pas nul. */
@Component({
  selector: 'app-lot-dialog',
  imports: [UiDialog, UiDialogFooter, UiButton, LotForm],
  providers: [CardName],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog [open]="target() !== null" [title]="title()" (closed)="done.emit()">
      @if (lot(); as value) {
        <app-lot-form [prints]="prints()" [lot]="value" (lotChange)="lot.set($event)" />
      }
      <div uiDialogFooter>
        @if (target()?.item) {
          <button type="button" uiButton variant="danger" icon="trash-2" [disabled]="pending()" (click)="remove()">Retirer</button>
        }
        <button type="button" uiButton [loading]="pending()" (click)="save()">{{ target()?.item ? 'Enregistrer' : 'Ajouter à la collection' }}</button>
      </div>
    </ui-dialog>
  `,
})
export class LotDialog {
  private readonly collection = inject(CollectionService);
  private readonly notifier = inject(Notifier);
  private readonly cardName = inject(CardName);

  readonly target = input<LotTarget | null>(null);
  readonly done = output();

  protected readonly lot = signal<Lot | null>(null);
  protected readonly pending = signal(false);
  protected readonly title = computed(() => {
    const card = this.target()?.card;
    return card ? this.cardName.transform(card) : '';
  });

  private readonly detail = httpResource<CardDetail>(() => {
    const card = this.target()?.card;
    return card ? `/api/cards/${encodeURIComponent(card.id)}` : undefined;
  });
  protected readonly prints = computed(() => {
    const card = this.target()?.card;
    return this.detail.hasValue() ? this.detail.value().prints : card ? [card.print] : [];
  });

  constructor() {
    effect(() => {
      const target = this.target();
      this.lot.set(
        target === null
          ? null
          : target.item
            ? {
                printId: target.card.print.id,
                quantity: target.item.quantity,
                finish: target.item.finish,
                lang: target.item.lang,
                condition: target.item.condition,
                locationId: target.item.locationId,
              }
            : newLot(target.card.print, untracked(this.collection.lastLot)),
      );
    });
  }

  protected save(): void {
    const lot = this.lot();
    const item = this.target()?.item;
    if (!lot) return;
    this.run(item ? this.collection.update(item.id, lot) : this.collection.add(lot), item ? 'Lot modifié.' : `${lot.quantity} × ${this.title()} ajouté à la collection.`);
  }

  protected remove(): void {
    const item = this.target()?.item;
    if (item) this.run(this.collection.remove(item.id), `${this.title()} retiré de la collection.`);
  }

  private run(action: ReturnType<CollectionService['add']>, message: string): void {
    this.pending.set(true);
    action.subscribe({
      next: () => {
        this.pending.set(false);
        this.notifier.success(message);
        this.done.emit();
      },
      error: (error: unknown) => {
        this.pending.set(false);
        this.notifier.error(error);
      },
    });
  }
}
