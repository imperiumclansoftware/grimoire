import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { UiIconButton } from 'ic-angular-uikit';

/** Quantité − n +. Le parent garde la valeur. */
@Component({
  selector: 'app-stepper',
  imports: [UiIconButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <button type="button" uiIconButton icon="minus" size="sm" [tooltip]="false" [label]="'Retirer un exemplaire : ' + label()" [disabled]="value() <= min()" (click)="valueChange.emit(value() - 1)"></button>
    <output class="num" [attr.aria-label]="'Quantité : ' + label()">{{ value() }}</output>
    <button type="button" uiIconButton icon="plus" size="sm" [tooltip]="false" [label]="'Ajouter un exemplaire : ' + label()" [disabled]="value() >= max()" (click)="valueChange.emit(value() + 1)"></button>
  `,
  styles: `:host { display: inline-flex; align-items: center; } output { min-width: 1.75rem; text-align: center; font-weight: 600; }`,
})
export class Stepper {
  readonly value = input.required<number>();
  readonly label = input.required<string>();
  readonly min = input(0);
  readonly max = input(999);
  readonly valueChange = output<number>();
}
