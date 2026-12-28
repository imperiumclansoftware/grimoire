import { HttpClient, httpResource } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, map, tap } from 'rxjs';
import { AuthService } from './auth.service';
import { latest } from './latest';
import { ImportReport, Lot, StorageLocation } from './models';

/** Écritures de la collection. `revision` change à chaque écriture : les listes affichées s'y abonnent pour se recharger. */
@Injectable({ providedIn: 'root' })
export class CollectionService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);

  readonly revision = signal(0);
  /** Derniers réglages d'ajout, repris pour la carte suivante (saisie en série). */
  readonly lastLot = signal<Pick<Lot, 'lang' | 'condition' | 'locationId'>>({ lang: 'fr', condition: 'NM', locationId: null });

  private readonly locationsResource = httpResource<{ items: StorageLocation[] }>(() =>
    this.auth.isAuthenticated() ? { url: '/api/collection/locations', params: { r: this.revision() } } : undefined,
  );
  readonly locations = latest(this.locationsResource);

  add(lot: Lot): Observable<void> {
    this.lastLot.set({ lang: lot.lang, condition: lot.condition, locationId: lot.locationId });
    return this.http.post<undefined>('/api/collection', lot).pipe(this.changed());
  }

  update(id: string, lot: Lot): Observable<void> {
    return this.http.put<undefined>(`/api/collection/${encodeURIComponent(id)}`, lot).pipe(this.changed());
  }

  remove(id: string): Observable<void> {
    return this.http.delete<undefined>(`/api/collection/${encodeURIComponent(id)}`).pipe(this.changed());
  }

  import(file: File): Observable<ImportReport> {
    const body = new FormData();
    body.append('file', file);
    return this.http.post<ImportReport>('/api/collection/import', body).pipe(this.changed());
  }

  export(): Observable<Blob> {
    return this.http.get('/api/collection/export', { responseType: 'blob' });
  }

  saveLocation(id: string | null, name: string, kind: string): Observable<void> {
    const body = { name, kind };
    const request = id ? this.http.put(`/api/collection/locations/${encodeURIComponent(id)}`, body) : this.http.post('/api/collection/locations', body);
    return request.pipe(
      map(() => undefined),
      this.changed(),
    );
  }

  removeLocation(id: string): Observable<void> {
    return this.http.delete<undefined>(`/api/collection/locations/${encodeURIComponent(id)}`).pipe(this.changed());
  }

  private changed<T>(): (source: Observable<T>) => Observable<T> {
    return tap<T>({ next: () => this.revision.update((n) => n + 1) });
  }
}
