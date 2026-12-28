import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';
import { Board, Deck, DeckInput } from './models';

@Injectable({ providedIn: 'root' })
export class DeckService {
  private readonly http = inject(HttpClient);

  create(input: DeckInput): Observable<string> {
    return this.http.post<{ id: string }>('/api/decks', input).pipe(map((r) => r.id));
  }

  update(id: string, input: DeckInput): Observable<Deck> {
    return this.http.put<Deck>(this.url(id), input);
  }

  remove(id: string): Observable<void> {
    return this.http.delete<undefined>(this.url(id));
  }

  duplicate(id: string): Observable<string> {
    return this.http.post<{ id: string }>(`${this.url(id)}/duplicate`, null).pipe(map((r) => r.id));
  }

  setCard(id: string, cardId: string, board: Board, quantity: number, printId: string | null = null): Observable<Deck> {
    return this.http.put<Deck>(`${this.url(id)}/cards`, { cardId, board, quantity, printId });
  }

  importList(id: string, text: string, replace: boolean): Observable<{ added: number; unknown: string[] }> {
    return this.http.post<{ added: number; unknown: string[] }>(`${this.url(id)}/import`, { text, replace });
  }

  exportList(id: string): Observable<string> {
    return this.http.get<{ text: string }>(`${this.url(id)}/export`).pipe(map((r) => r.text));
  }

  private url(id: string): string {
    return `/api/decks/${encodeURIComponent(id)}`;
  }
}
