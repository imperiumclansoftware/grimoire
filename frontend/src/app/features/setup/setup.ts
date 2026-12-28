import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { AbstractControl, FormBuilder, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { errorMessage } from '../../core/latest';

const sameAsPassword = (control: AbstractControl): ValidationErrors | null =>
  control.value === control.parent?.get('password')?.value ? null : { mismatch: true };

/**
 * Installation : création du premier administrateur, possible tant qu'aucun compte n'existe.
 * Le code d'installation est affiché dans les journaux du serveur.
 */
@Component({
  selector: 'app-setup',
  imports: [ReactiveFormsModule, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <main>
      <img src="icons/icon.svg" alt="" width="72" height="72" />
      <h1>Bienvenue dans Grimoire</h1>
      <p class="muted">Créez le compte administrateur. Vous ajouterez ensuite les autres membres depuis l’administration.</p>
      <form class="panel stack" [formGroup]="form" (ngSubmit)="submit()">
        <ui-text-field
          label="Code d’installation"
          formControlName="code"
          autocomplete="off"
          placeholder="XXXX-XXXX-XXXX-XXXX"
          hint="Affiché dans les journaux du serveur (docker compose logs grimoire)."
        />
        <ui-text-field label="E-mail" type="email" formControlName="email" autocomplete="username" />
        <ui-text-field label="Nom affiché aux autres membres" formControlName="displayName" autocomplete="nickname" />
        <ui-text-field label="Mot de passe" type="password" formControlName="password" autocomplete="new-password" hint="12 caractères au moins, difficile à deviner." />
        <ui-text-field
          label="Confirmation du mot de passe"
          type="password"
          formControlName="confirm"
          autocomplete="new-password"
          [error]="form.controls.confirm.touched && form.controls.confirm.hasError('mismatch') ? 'Les mots de passe ne correspondent pas.' : null"
        />
        @if (error(); as message) {
          <ui-alert tone="danger" [autoHide]="false">{{ message }}</ui-alert>
        }
        <button type="submit" uiButton block size="lg" [loading]="pending()">Créer le compte administrateur</button>
      </form>
    </main>
  `,
  styles: `
    main { display: grid; justify-items: center; align-content: center; gap: var(--ui-space-3); min-height: 100dvh; padding: var(--ui-space-4); text-align: center; }
    p { max-width: 28rem; }
    form { width: min(100%, 26rem); margin-top: var(--ui-space-4); text-align: start; }
  `,
})
export class Setup {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly error = signal<string | null>(null);
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    code: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    displayName: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(40)]],
    password: ['', [Validators.required, Validators.minLength(12)]],
    confirm: ['', [Validators.required, sameAsPassword]],
  });

  constructor() {
    this.form.controls.password.valueChanges.subscribe(() => this.form.controls.confirm.updateValueAndValidity({ emitEvent: false }));
  }

  protected submit(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) {
      this.error.set(this.form.controls.confirm.hasError('mismatch') ? 'Les mots de passe ne correspondent pas.' : 'Complétez tous les champs : mot de passe de 12 caractères au moins.');
      return;
    }
    const { code, email, displayName, password } = this.form.getRawValue();
    this.pending.set(true);
    this.error.set(null);
    this.auth.setup({ code: code.trim(), email, displayName: displayName.trim(), password }).subscribe({
      next: () => void this.router.navigate(['/']),
      error: (error: unknown) => {
        this.error.set(errorMessage(error));
        this.pending.set(false);
      },
    });
  }
}
