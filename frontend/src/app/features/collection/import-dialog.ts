import { ChangeDetectionStrategy, Component, inject, input, output, signal } from '@angular/core';
import { UiAlert, UiButton, UiDialog, UiDialogFooter } from 'ic-angular-uikit';
import { CollectionService } from '../../core/collection.service';
import { errorMessage } from '../../core/latest';
import { ImportReport } from '../../core/models';

@Component({
  selector: 'app-import-dialog',
  imports: [UiDialog, UiDialogFooter, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog [title]="'Importer une collection'" [open]="open()" (closed)="close()">
      <div class="stack">
        @if (report(); as r) {
          <ui-alert [tone]="r.unknownCount ? 'warning' : 'success'" [autoHide]="false" [title]="r.imported + ' cartes importées'">
            {{ r.unknownCount === 1 ? '1 ligne n’a pas été reconnue et a été ignorée.' : r.unknownCount ? r.unknownCount + ' lignes n’ont pas été reconnues et ont été ignorées.' : 'Toutes les lignes ont été reconnues.' }}
          </ui-alert>
          @if (r.unknown.length) {
            <ul class="unknown small">
              @for (u of r.unknown; track u.line) {
                <li>Ligne {{ u.line }} : {{ u.name }}</li>
              }
            </ul>
          }
        } @else {
          <p>Choisissez un export CSV de ManaBox, Moxfield, Archidekt, Deckbox, Dragon Shield ou Grimoire (5 Mo et 20 000 lignes au maximum).</p>
          <p class="muted small">Les cartes s’ajoutent à votre collection. Importer deux fois le même fichier double donc les quantités.</p>
          <input type="file" accept=".csv,.txt,text/csv" aria-label="Fichier CSV" (change)="choose($event)" />
          @if (error(); as message) {
            <ui-alert tone="danger" [autoHide]="false">{{ message }}</ui-alert>
          }
        }
      </div>
      <div uiDialogFooter>
        @if (report()) {
          <button type="button" uiButton (click)="close()">Terminer</button>
        } @else {
          <button type="button" uiButton icon="upload" [disabled]="!file()" [loading]="pending()" (click)="send()">Importer</button>
        }
      </div>
    </ui-dialog>
  `,
  styles: `.unknown { max-height: 14rem; overflow: auto; margin: 0; padding-inline-start: 1.2rem; }`,
})
export class ImportDialog {
  private readonly collection = inject(CollectionService);

  readonly open = input(false);
  readonly done = output();
  protected readonly file = signal<File | null>(null);
  protected readonly pending = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly report = signal<ImportReport | null>(null);

  protected choose(event: Event): void {
    this.file.set((event.target as HTMLInputElement).files?.[0] ?? null);
    this.error.set(null);
  }

  protected send(): void {
    const file = this.file();
    if (!file) return;
    this.pending.set(true);
    this.collection.import(file).subscribe({
      next: (report) => {
        this.pending.set(false);
        this.report.set(report);
      },
      error: (error: unknown) => {
        this.pending.set(false);
        this.error.set(errorMessage(error));
      },
    });
  }

  protected close(): void {
    this.report.set(null);
    this.file.set(null);
    this.error.set(null);
    this.done.emit();
  }
}
