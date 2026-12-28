import { HttpClient, httpResource } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { UiAlert, UiBadge, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiSwitch, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { Account } from '../../core/models';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-admin',
  imports: [ReactiveFormsModule, UiAlert, UiBadge, UiButton, UiDialog, UiDialogFooter, UiIconButton, UiSwitch, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <h1>Comptes des membres</h1>
      @if (users.error()) {
        <ui-alert tone="danger" [autoHide]="false">Cette page est réservée aux administrateurs.</ui-alert>
      } @else {
        <form class="panel stack" [formGroup]="form" (ngSubmit)="create()">
          <h2>Nouveau membre</h2>
          <div class="fields">
            <ui-text-field label="E-mail" type="email" autocomplete="off" formControlName="email" />
            <ui-text-field label="Nom affiché" autocomplete="off" formControlName="displayName" [maxLength]="40" />
          </div>
          <ui-switch formControlName="admin">Administrateur</ui-switch>
          <div><button type="submit" uiButton icon="plus">Créer le compte</button></div>
        </form>
        @if (users.hasValue()) {
          <ul>
            @for (u of users.value().items; track u.id) {
              <li>
                <div><strong>{{ u.displayName }}</strong> @if (u.admin) { <ui-badge>Administrateur</ui-badge> }<p class="small muted">{{ u.email }}</p></div>
                @if (confirming() === u.id) {
                  <button type="button" uiButton variant="danger" size="sm" (click)="remove(u)">Supprimer le compte et sa collection</button>
                  <button type="button" uiButton variant="ghost" size="sm" (click)="confirming.set(null)">Annuler</button>
                } @else {
                  <button type="button" uiIconButton icon="key-round" [label]="'Nouveau mot de passe pour ' + u.displayName" (click)="reset(u)"></button>
                  <button type="button" uiIconButton icon="trash-2" [label]="'Supprimer ' + u.displayName" [disabled]="u.id === auth.currentUser()?.id" (click)="confirming.set(u.id)"></button>
                }
              </li>
            }
          </ul>
        }
      }
    </div>
    <ui-dialog size="sm" [title]="'Mot de passe provisoire'" [open]="secret() !== null" [closeOnBackdrop]="false" (closed)="secret.set(null)">
      <div class="stack">
        <p>Transmettez-le à {{ secretFor() }}. Il ne sera plus affiché ensuite.</p>
        <code>{{ secret() }}</code>
        <p class="small muted">Le membre peut le changer depuis la page Compte.</p>
      </div>
      <div uiDialogFooter><button type="button" uiButton (click)="secret.set(null)">C’est noté</button></div>
    </ui-dialog>
  `,
  styles: `
    .narrow { max-width: 48rem; }
    ul { padding: 0; margin: 0; list-style: none; }
    li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--ui-space-2); padding: var(--ui-space-3) 0; border-top: 1px solid var(--ui-color-border); }
    li > div { margin-inline-end: auto; }
    code { padding: var(--ui-space-3); font-family: var(--ui-font-family-mono); font-size: 1.1rem; user-select: all; background: var(--ui-color-surface-sunken); border-radius: var(--ui-radius-md); }
  `,
})
export class Admin {
  private readonly http = inject(HttpClient);
  private readonly notifier = inject(Notifier);
  protected readonly auth = inject(AuthService);

  protected readonly users = httpResource<{ items: Account[] }>(() => '/api/admin/users');
  protected readonly confirming = signal<string | null>(null);
  protected readonly secret = signal<string | null>(null);
  protected readonly secretFor = signal('');
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    displayName: ['', [Validators.required, Validators.minLength(2)]],
    admin: [false],
  });

  protected create(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) return;
    const input = this.form.getRawValue();
    this.http.post<{ temporaryPassword: string }>('/api/admin/users', input).subscribe({
      next: (r) => {
        this.reveal(input.displayName, r.temporaryPassword);
        this.form.reset();
        this.users.reload();
      },
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  protected reset(user: Account): void {
    this.http.post<{ temporaryPassword: string }>(`/api/admin/users/${encodeURIComponent(user.id)}/password`, null).subscribe({
      next: (r) => this.reveal(user.displayName, r.temporaryPassword),
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  protected remove(user: Account): void {
    this.http.delete(`/api/admin/users/${encodeURIComponent(user.id)}`).subscribe({
      next: () => {
        this.confirming.set(null);
        this.users.reload();
        this.notifier.success(`Compte de ${user.displayName} supprimé.`);
      },
      error: (e: unknown) => this.notifier.error(e),
    });
  }

  private reveal(name: string, password: string): void {
    this.secretFor.set(name);
    this.secret.set(password);
  }
}
