import { Pipe, PipeTransform } from '@angular/core';

const euros = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

/** « 12,50 € », ou « — » quand Scryfall ne connaît pas le prix. */
@Pipe({ name: 'price' })
export class Price implements PipeTransform {
  transform(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : euros.format(value);
  }
}
