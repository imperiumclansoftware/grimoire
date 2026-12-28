import { Pipe, PipeTransform, inject } from '@angular/core';
import { AuthService } from '../core/auth.service';
import { CardSummary } from '../core/models';

/** Nom dans la langue préférée. Impur à dessein : il suit le changement de préférence. */
@Pipe({ name: 'cardName', pure: false })
export class CardName implements PipeTransform {
  private readonly auth = inject(AuthService);

  transform(card: Pick<CardSummary, 'name' | 'frName'>): string {
    return this.auth.cardLang() === 'fr' ? (card.frName ?? card.name) : card.name;
  }
}
