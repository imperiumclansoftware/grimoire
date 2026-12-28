import { ChangeDetectionStrategy, Component, input, output } from '@angular/core';
import { COLORS } from '../core/labels';

/** Filtre WUBRG + incolore : plusieurs couleurs = la carte doit toutes les avoir. */
@Component({
  selector: 'app-color-filter',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @for (c of all; track c) {
      <button type="button" [attr.aria-pressed]="value().includes(c)" [attr.aria-label]="names[c]" [title]="names[c]" (click)="toggle(c)"><i [class]="'ms ms-cost ms-' + c.toLowerCase()" aria-hidden="true"></i></button>
    }
  `,
  styles: `
    :host { display: inline-flex; gap: 2px; }
    button {
      display: grid; place-items: center; inline-size: 2.75rem; block-size: 2.75rem; padding: 0; font-size: 1.15rem;
      background: none; border: 2px solid transparent; border-radius: 50%; cursor: pointer; opacity: 0.55;
    }
    button:hover { opacity: 0.85; }
    button[aria-pressed='true'] { opacity: 1; border-color: var(--ui-color-primary-text); }
  `,
  host: { role: 'group', 'aria-label': 'Couleurs' },
})
export class ColorFilter {
  protected readonly all = ['W', 'U', 'B', 'R', 'G', 'C'];
  protected readonly names = COLORS;
  readonly value = input('');
  readonly valueChange = output<string>();

  protected toggle(color: string): void {
    const current = this.value();
    if (color === 'C') {
      this.valueChange.emit(current === 'C' ? '' : 'C');
      return;
    }
    const next = current.includes(color) ? current.replace(color, '') : current + color;
    this.valueChange.emit([...'WUBRG'].filter((c) => next.includes(c)).join(''));
  }
}
