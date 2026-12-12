import {
  Component,
  ElementRef,
  OnDestroy,
  input,
  output,
  signal,
  viewChild,
} from '@angular/core';

const ALLOWED_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const MAX_SOURCE_BYTES = 10 * 1024 * 1024;
const MAX_UPLOAD_EDGE = 1600;
const JPEG_QUALITY = 0.86;

@Component({
  selector: 'app-camera-capture',
  standalone: true,
  templateUrl: './camera-capture.component.html',
})
export class CameraCaptureComponent implements OnDestroy {
  public readonly label = input<string>('Fresh photograph (EXIF stripped)');
  public readonly helperText = input<string>('Center the object clearly in frame before capturing.');
  public readonly disabled = input<boolean>(false);

  public readonly photoReady = output<File | null>();

  private readonly _videoRef = viewChild<ElementRef<HTMLVideoElement>>('videoPreview');

  protected readonly isCameraOpen = signal<boolean>(false);
  protected readonly isProcessing = signal<boolean>(false);
  protected readonly previewUrl = signal<string | null>(null);
  protected readonly capturedInfo = signal<string | null>(null);
  protected readonly captureError = signal<string | null>(null);

  private _stream: MediaStream | null = null;

  public ngOnDestroy(): void {
    this.stopCamera();
    this.revokePreviewUrl();
  }

  public reset(): void {
    this.stopCamera();
    this.revokePreviewUrl();
    this.capturedInfo.set(null);
    this.captureError.set(null);
  }

  protected async onOpenCamera(): Promise<void> {
    if (this.disabled()) {
      return;
    }

    this.captureError.set(null);

    if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
      this.captureError.set('Live camera is unavailable in this browser — use "Choose / take photo" below.');
      return;
    }

    try {
      this._stream = await navigator.mediaDevices.getUserMedia({
        video: {
          facingMode: { ideal: 'environment' },
          width: { ideal: 1600 },
          height: { ideal: 1200 },
        },
        audio: false,
      });

      this.isCameraOpen.set(true);

      // Attach stream after the video element renders in the next microtask.
      setTimeout(() => {
        const video = this._videoRef()?.nativeElement;
        if (video && this._stream) {
          video.srcObject = this._stream;
          void video.play();
        }
      }, 0);
    } catch {
      this.stopCamera();
      this.captureError.set('Camera permission was declined or unavailable — use "Choose / take photo" below.');
    }
  }

  protected onCloseCamera(): void {
    this.stopCamera();
  }

  protected async onCaptureFrame(): Promise<void> {
    const video = this._videoRef()?.nativeElement;
    if (!video || video.videoWidth === 0 || video.videoHeight === 0) {
      this.captureError.set('Camera is still warming up — please try again in a moment.');
      return;
    }

    this.isProcessing.set(true);
    this.captureError.set(null);

    try {
      const file = await this.canvasToResizedJpeg(video, video.videoWidth, video.videoHeight, 'symbolon-capture.jpg');
      this.stopCamera();
      this.setCapturedFile(file);
    } catch {
      this.captureError.set('Could not capture frame from camera. Please try again.');
    } finally {
      this.isProcessing.set(false);
    }
  }

  protected async onFileSelected(event: Event): Promise<void> {
    this.captureError.set(null);
    const inputEl = event.target as HTMLInputElement | null;
    const rawFile = inputEl?.files?.[0] ?? null;

    if (inputEl !== null) {
      inputEl.value = '';
    }

    if (rawFile === null) {
      return;
    }

    if (!ALLOWED_TYPES.has(rawFile.type)) {
      this.captureError.set('Please select a JPEG, PNG, or WebP photograph.');
      return;
    }

    if (rawFile.size > MAX_SOURCE_BYTES) {
      this.captureError.set('Photograph must be 10 MB or smaller.');
      return;
    }

    this.isProcessing.set(true);

    try {
      const processed = await this.resizeImageFile(rawFile);
      this.stopCamera();
      this.setCapturedFile(processed);
    } catch {
      // Fallback to original validated file if client canvas decoding fails.
      this.setCapturedFile(rawFile);
    } finally {
      this.isProcessing.set(false);
    }
  }

  protected onClear(): void {
    if (this.disabled()) {
      return;
    }

    this.revokePreviewUrl();
    this.capturedInfo.set(null);
    this.captureError.set(null);
    this.photoReady.emit(null);
  }

  private setCapturedFile(file: File): void {
    this.revokePreviewUrl();
    const url = URL.createObjectURL(file);
    this.previewUrl.set(url);
    const kb = Math.max(1, Math.round(file.size / 1024));
    this.capturedInfo.set(`${file.name} (${kb} KB)`);
    this.photoReady.emit(file);
  }

  private resizeImageFile(file: File): Promise<File> {
    return new Promise<File>((resolve, reject) => {
      const objectUrl = URL.createObjectURL(file);
      const img = new Image();

      img.onload = () => {
        URL.revokeObjectURL(objectUrl);
        this.canvasToResizedJpeg(img, img.naturalWidth, img.naturalHeight, 'symbolon-photo.jpg')
          .then(resolve)
          .catch(reject);
      };

      img.onerror = () => {
        URL.revokeObjectURL(objectUrl);
        reject(new Error('Image decode failed.'));
      };

      img.src = objectUrl;
    });
  }

  private canvasToResizedJpeg(
    source: CanvasImageSource,
    srcW: number,
    srcH: number,
    filename: string
  ): Promise<File> {
    return new Promise<File>((resolve, reject) => {
      const longest = Math.max(srcW, srcH);
      const scale = longest > MAX_UPLOAD_EDGE ? MAX_UPLOAD_EDGE / longest : 1;
      const targetW = Math.max(1, Math.round(srcW * scale));
      const targetH = Math.max(1, Math.round(srcH * scale));

      const canvas = document.createElement('canvas');
      canvas.width = targetW;
      canvas.height = targetH;

      const ctx = canvas.getContext('2d');
      if (ctx === null) {
        reject(new Error('Canvas context unavailable.'));
        return;
      }

      ctx.drawImage(source, 0, 0, targetW, targetH);

      canvas.toBlob(
        (blob) => {
          if (blob === null) {
            reject(new Error('Image encoding failed.'));
            return;
          }
          resolve(new File([blob], filename, { type: 'image/jpeg' }));
        },
        'image/jpeg',
        JPEG_QUALITY
      );
    });
  }

  private stopCamera(): void {
    if (this._stream !== null) {
      for (const track of this._stream.getTracks()) {
        track.stop();
      }
      this._stream = null;
    }
    this.isCameraOpen.set(false);
  }

  private revokePreviewUrl(): void {
    const current = this.previewUrl();
    if (current !== null) {
      URL.revokeObjectURL(current);
      this.previewUrl.set(null);
    }
  }
}
