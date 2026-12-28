import { ChangeDetectionStrategy, Component, inject, input, output, signal } from '@angular/core';
import { UiButton, UiDialog, UiIconButton, UiSelect, UiTextField } from 'ic-angular-uikit';
import { Observable } from 'rxjs';
import { CollectionService } from '../../core/collection.service';
import { LOCATION_KINDS, labelOf } from '../../core/labels';
import { StorageLocation } from '../../core/models';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-locations-dialog',
  imports: [UiDialog, UiButton, UiIconButton, UiSelect, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog [title]="'Rangements'" [open]="open()" (closed)="done.emit()">
      <div class="stack">
        <form class="fields" (submit)="$event.preventDefault(); save()">
          <ui-text-field [label]="editing() ? 'Renommer' : 'Nouveau rangement'" [value]="name()" [maxLength]="80" placeholder="Classeur rouge" (valueChange)="name.set($event)" />
          <ui-select label="Genre" [options]="kinds" [value]="kind()" (selectionChange)="kind.set($event?.value ?? 'binder')" />
          <button type="submit" uiButton [disabled]="!name().trim()">{{ editing() ? 'Enregistrer' : 'Créer' }}</button>
        </form>
        <ul>
          @for (l of service.locations()?.items ?? []; track l.id) {
            <li>
              <div><strong>{{ l.name }}</strong><p class="small muted num">{{ label(l.kind) }} · {{ l.cards }} cartes</p></div>
              @if (confirming() === l.id) {
                <button type="button" uiButton variant="danger" size="sm" (click)="remove(l)">Supprimer, garder les cartes</button>
                <button type="button" uiButton variant="ghost" size="sm" (click)="confirming.set(null)">Annuler</button>
              } @else {
                <button type="button" uiIconButton icon="pencil" size="sm" [label]="'Modifier ' + l.name" (click)="edit(l)"></button>
                <button type="button" uiIconButton icon="trash-2" size="sm" [label]="'Supprimer ' + l.name" (click)="confirming.set(l.id)"></button>
              }
            </li>
          } @empty {
            <li class="muted">Créez un rangement pour chaque classeur ou boîte : vous saurez où retrouver vos cartes.</li>
          }
        </ul>
      </div>
    </ui-dialog>
  `,
  styles: `
    .fields { align-items: start; }
    ul { display: grid; gap: var(--ui-space-1); padding: 0; margin: 0; list-style: none; }
    li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--ui-space-1); padding: var(--ui-space-2) 0; border-top: 1px solid var(--ui-color-border); }
    li > div { margin-inline-end: auto; }
  `,
})
export class LocationsDialog {
  protected readonly service = inject(CollectionService);
  private readonly notifier = inject(Notifier);

  readonly open = input(false);
  readonly done = output();

  protected readonly kinds = LOCATION_KINDS;
  protected readonly name = signal('');
  protected readonly kind = signal('binder');
  protected readonly editing = signal<string | null>(null);
  protected readonly confirming = signal<string | null>(null);

  protected label(kind: string): string {
    return labelOf(LOCATION_KINDS, kind);
  }

  protected edit(location: StorageLocation): void {
    this.editing.set(location.id);
    this.name.set(location.name);
    this.kind.set(location.kind);
  }

  protected save(): void {
    const name = this.name().trim();
    if (name) this.run(this.service.saveLocation(this.editing(), name, this.kind()), `Rangement « ${name} » enregistré.`);
  }

  protected remove(location: StorageLocation): void {
    this.run(this.service.removeLocation(location.id), `Rangement « ${location.name} » supprimé, cartes conservées.`);
  }

  private run(action: Observable<void>, message: string): void {
    action.subscribe({
      next: () => {
        this.notifier.success(message);
        this.editing.set(null);
        this.confirming.set(null);
        this.name.set('');
      },
      error: (error: unknown) => this.notifier.error(error),
    });
  }
}
