import { HttpClient } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, afterNextRender, computed, inject, signal, viewChild } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { UiAlert, UiButton, UiIcon, UiIconButton } from 'ic-angular-uikit';
import { CollectionService } from '../../core/collection.service';
import { CardDetail, CardPrint, Lot, ScanCandidate } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { CardImage } from '../../shared/card-image';
import { CardName } from '../../shared/card-name';
import { LotForm, newLot } from '../../shared/lot-form';
import { BOXES, Box, fingerprints } from './fingerprint';

type CameraState = 'starting' | 'on' | 'denied' | 'unavailable';

/** Taille de travail : suffisante pour l'empreinte, rapide sur un téléphone modeste. */
const WIDTH = 252;
const HEIGHT = 352;
const PAUSE_MS = 250;
/** Sous cette distance, une seule lecture suffit ; sinon il en faut deux identiques de suite. */
const OBVIOUS = 90;
/** Lectures sans la carte déjà traitée avant de pouvoir la proposer à nouveau (exemplaire suivant). */
const GONE = 2;
/** Photo importée : la carte peut occuper une part variable de l'image. */
const PHOTO_BOXES: readonly Box[] = [0.92, 0.84, 1, 0.96, 0.88, 0.8, 0.76, 0.7].map((z) => ({ x: (1 - z) / 2, y: (1 - z) / 2, w: z, h: z }));

@Component({
  selector: 'app-scan',
  imports: [UiAlert, UiButton, UiIcon, UiIconButton, CardImage, CardName, LotForm],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './scan.html',
  styleUrl: './scan.scss',
})
export class Scan {
  private readonly http = inject(HttpClient);
  private readonly collection = inject(CollectionService);
  private readonly notifier = inject(Notifier);

  private readonly video = viewChild.required<ElementRef<HTMLVideoElement>>('video');
  private readonly guide = viewChild.required<ElementRef<HTMLElement>>('guide');
  private readonly canvas = document.createElement('canvas');
  private stream: MediaStream | null = null;
  private stopped = false;
  private previous: string | null = null;
  /** Carte qui vient d'être ajoutée ou ignorée, sans doute encore sous l'objectif. */
  private handled: string | null = null;
  private misses = 0;

  protected readonly camera = signal<CameraState>('starting');
  protected readonly torch = signal<boolean | null>(null);
  protected readonly offline = signal(false);
  protected readonly candidates = signal<readonly ScanCandidate[]>([]);
  protected readonly selected = signal<ScanCandidate | null>(null);
  protected readonly prints = signal<readonly CardPrint[]>([]);
  protected readonly lot = signal<Lot | null>(null);
  protected readonly pending = signal(false);
  protected readonly noMatch = signal(false);
  protected readonly added = signal(0);

  protected readonly others = computed(() => this.candidates().filter((c) => c.id !== this.selected()?.id));
  protected readonly print = computed(() => this.prints().find((p) => p.id === this.lot()?.printId) ?? this.selected()?.print);

  constructor() {
    this.canvas.width = WIDTH;
    this.canvas.height = HEIGHT;
    afterNextRender(() => void this.start());
    inject(DestroyRef).onDestroy(() => {
      this.stopped = true;
      this.stream?.getTracks().forEach((track) => track.stop());
    });
  }

  protected async start(): Promise<void> {
    this.camera.set('starting');
    if (!('mediaDevices' in navigator)) {
      this.camera.set('unavailable');
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } });
      if (this.stopped) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      this.stream = stream;
      const video = this.video().nativeElement;
      video.srcObject = stream;
      await video.play();
      const capabilities = stream.getVideoTracks()[0].getCapabilities() as MediaTrackCapabilities & { torch?: boolean };
      this.torch.set(capabilities.torch ? false : null);
      this.camera.set('on');
      void this.loop();
    } catch (error) {
      this.camera.set(error instanceof DOMException && error.name === 'NotAllowedError' ? 'denied' : 'unavailable');
    }
  }

  protected async toggleTorch(): Promise<void> {
    const on = !this.torch();
    try {
      await this.stream?.getVideoTracks()[0].applyConstraints({ advanced: [{ torch: on } as MediaTrackConstraintSet] });
      this.torch.set(on);
    } catch {
      this.torch.set(null);
    }
  }

  protected async photo(event: Event): Promise<void> {
    const field = event.target as HTMLInputElement;
    const file = field.files?.[0];
    field.value = '';
    if (!file) return;
    this.noMatch.set(false);
    try {
      const image = await createImageBitmap(file);
      // Plus grand rectangle au format d'une carte, centré.
      const width = Math.min(image.width, (image.height * 63) / 88);
      const height = (width * 88) / 63;
      const found = await this.identify(image, (image.width - width) / 2, (image.height - height) / 2, width, height, PHOTO_BOXES);
      image.close();
      if (found.length) this.select(found[0], found);
      else this.noMatch.set(true);
    } catch (error) {
      this.notifier.error(error);
    }
  }

  protected select(candidate: ScanCandidate, all: readonly ScanCandidate[] = this.candidates()): void {
    this.candidates.set(all);
    this.selected.set(candidate);
    this.prints.set([candidate.print]);
    this.lot.set(newLot(candidate.print, this.collection.lastLot()));
    this.http.get<CardDetail>(`/api/cards/${encodeURIComponent(candidate.id)}`).subscribe({
      next: (card) => {
        if (this.selected()?.id === card.id) this.prints.set(card.prints);
      },
      error: (error: unknown) => this.notifier.error(error),
    });
  }

  protected add(): void {
    const lot = this.lot();
    if (!lot) return;
    this.pending.set(true);
    this.collection.add(lot).subscribe({
      next: () => {
        this.pending.set(false);
        this.added.update((n) => n + lot.quantity);
        this.resume();
      },
      error: (error: unknown) => {
        this.pending.set(false);
        this.notifier.error(error);
      },
    });
  }

  protected resume(): void {
    this.handled = this.candidates().at(0)?.id ?? null;
    this.misses = 0;
    this.selected.set(null);
    this.lot.set(null);
    this.candidates.set([]);
    this.noMatch.set(false);
    this.previous = null;
  }

  private async loop(): Promise<void> {
    while (!this.stopped) {
      if (this.selected() === null && document.visibilityState === 'visible') {
        try {
          await this.look();
          this.offline.set(false);
        } catch {
          this.offline.set(true);
          await pause(2000);
        }
      }
      await pause(PAUSE_MS);
    }
  }

  private async look(): Promise<void> {
    const area = this.guideInVideo();
    if (!area) return;
    const found = await this.identify(this.video().nativeElement, area.x, area.y, area.w, area.h, BOXES);
    const best = found.at(0);
    if (this.selected() !== null || this.stopped) return;
    if (this.handled !== null) {
      if (best?.certain && best.id === this.handled) {
        this.misses = 0;
        return;
      }
      if (++this.misses >= GONE || best?.certain) this.handled = null;
    }
    if (best?.certain && (best.distance <= OBVIOUS || best.id === this.previous)) {
      // Absent de Safari.
      if ('vibrate' in navigator) navigator.vibrate(60);
      this.select(best, found);
    }
    this.previous = best?.certain ? best.id : null;
  }

  private async identify(source: CanvasImageSource, x: number, y: number, w: number, h: number, boxes: readonly Box[]): Promise<readonly ScanCandidate[]> {
    const context = this.canvas.getContext('2d', { willReadFrequently: true });
    if (!context) return [];
    context.imageSmoothingQuality = 'high';
    context.drawImage(source, x, y, w, h, 0, 0, WIDTH, HEIGHT);
    const hashes = fingerprints(context.getImageData(0, 0, WIDTH, HEIGHT).data, WIDTH, HEIGHT, boxes);
    return (await firstValueFrom(this.http.post<{ items: ScanCandidate[] }>('/api/scan/match', { hashes }))).items;
  }

  /** Zone du guide en pixels de la vidéo, affichée en object-fit: cover. */
  private guideInVideo(): Box | null {
    const video = this.video().nativeElement;
    if (!video.videoWidth) return null;
    const frame = video.getBoundingClientRect();
    const guide = this.guide().nativeElement.getBoundingClientRect();
    const scale = Math.max(frame.width / video.videoWidth, frame.height / video.videoHeight);
    return {
      x: (guide.left - frame.left - (frame.width - video.videoWidth * scale) / 2) / scale,
      y: (guide.top - frame.top - (frame.height - video.videoHeight * scale) / 2) / scale,
      w: guide.width / scale,
      h: guide.height / scale,
    };
  }
}

function pause(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}
