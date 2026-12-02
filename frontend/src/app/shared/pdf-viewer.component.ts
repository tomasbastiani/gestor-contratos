import {
  AfterViewInit, Component, ElementRef, OnDestroy, effect, inject, input, output, signal, untracked, viewChild,
} from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import * as pdfjsLib from 'pdfjs-dist';
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist';
import type { TextItem } from 'pdfjs-dist/types/src/display/api';
import { ContractsService } from '../core/contracts.service';
import { findQuote } from './text-match';
import { apiErrorMessage } from './errors';

pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/pdfjs/pdf.worker.min.js';

interface HighlightRect {
  left: number;
  top: number;
  width: number;
  height: number;
}

/**
 * Visor de PDF con navegación por páginas y resaltado de una cita.
 * Si el PDF original fue eliminado, muestra el texto guardado de la página.
 */
@Component({
  selector: 'app-pdf-viewer',
  standalone: true,
  imports: [MatButtonModule, MatIconModule, MatProgressBarModule],
  template: `
    <div class="toolbar">
      <button mat-icon-button (click)="go(page() - 1)" [disabled]="page() <= 1" aria-label="Página anterior"><mat-icon>chevron_left</mat-icon></button>
      <span class="small">Página {{ page() }} de {{ numPages() || '…' }}</span>
      <button mat-icon-button (click)="go(page() + 1)" [disabled]="page() >= numPages()" aria-label="Página siguiente"><mat-icon>chevron_right</mat-icon></button>
      <span class="spacer"></span>
      <button mat-icon-button (click)="zoom(-0.15)" aria-label="Alejar"><mat-icon>zoom_out</mat-icon></button>
      <button mat-icon-button (click)="zoom(0.15)" aria-label="Acercar"><mat-icon>zoom_in</mat-icon></button>
      @if (hasFile()) {
        <button mat-icon-button (click)="download()" aria-label="Descargar PDF"><mat-icon>download</mat-icon></button>
      }
    </div>
    @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
    @if (highlight() && notFound()) {
      <div class="warn-box small">No se pudo ubicar la cita en esta página del PDF. Verificá visualmente.</div>
    }
    @if (error()) { <div class="error-box">{{ error() }}</div> }
    <div class="stage" #stage>
      @if (hasFile()) {
        <div class="page-wrap" [style.width.px]="cssWidth()" [style.height.px]="cssHeight()">
          <canvas #canvas></canvas>
          @for (r of rects(); track $index) {
            <div class="hl" [style.left.px]="r.left" [style.top.px]="r.top" [style.width.px]="r.width" [style.height.px]="r.height"></div>
          }
        </div>
      } @else {
        <div class="text-only">
          <div class="muted small">El PDF original fue eliminado. Se muestra el texto guardado de la página.</div>
          <pre>@for (part of textParts(); track $index) {@if (part.hl) {<mark class="hl">{{ part.text }}</mark>} @else {{{ part.text }}}}</pre>
        </div>
      }
    </div>
  `,
  styles: `
    :host { display: flex; flex-direction: column; height: 100%; min-height: 0; background: #eceff1; border-radius: 8px; overflow: hidden; }
    .toolbar { display: flex; align-items: center; gap: 4px; padding: 2px 8px; background: #fff; border-bottom: 1px solid var(--border); }
    .stage { flex: 1; overflow: auto; padding: 12px; min-height: 0; }
    .page-wrap { position: relative; margin: 0 auto; box-shadow: 0 1px 4px rgba(0,0,0,.25); background: #fff; }
    canvas { display: block; width: 100%; height: 100%; }
    .hl { position: absolute; background: rgba(255, 213, 0, .45); outline: 2px solid rgba(230, 150, 0, .9); border-radius: 2px; pointer-events: none; }
    .warn-box, .error-box { margin: 8px; }
    .text-only { background: #fff; padding: 16px; border-radius: 6px; }
    .text-only pre { white-space: pre-wrap; font-family: inherit; font-size: 13px; line-height: 1.5; }
  `,
})
export class PdfViewerComponent implements AfterViewInit, OnDestroy {
  private contracts = inject(ContractsService);

  contractId = input.required<number>();
  documentId = input.required<number>();
  hasFile = input(true);
  requestedPage = input<number | null>(1, { alias: 'page' });
  highlight = input<string | null>(null);
  fileName = input('contrato.pdf');
  pageChange = output<number>();

  private canvasRef = viewChild<ElementRef<HTMLCanvasElement>>('canvas');
  private stageRef = viewChild<ElementRef<HTMLDivElement>>('stage');

  page = signal(1);
  numPages = signal(0);
  loading = signal(false);
  error = signal('');
  rects = signal<HighlightRect[]>([]);
  notFound = signal(false);
  cssWidth = signal(0);
  cssHeight = signal(0);
  textParts = signal<{ text: string; hl: boolean }[]>([]);

  private pdf: PDFDocumentProxy | null = null;
  private renderTask: RenderTask | null = null;
  private zoomFactor = 1;
  private pagesText: { page_number: number; text: string }[] = [];
  private viewReady = false;

  constructor() {
    // Cambio de documento: recargar.
    effect(() => {
      const c = this.contractId();
      const d = this.documentId();
      const file = this.hasFile();
      untracked(() => this.load(c, d, file));
    });
    // Página o cita pedidas desde afuera.
    effect(() => {
      const p = this.requestedPage();
      this.highlight();
      untracked(() => {
        if (p && p !== this.page()) this.page.set(p);
        this.render();
      });
    });
  }

  ngAfterViewInit(): void {
    this.viewReady = true;
    this.render();
  }

  ngOnDestroy(): void {
    this.renderTask?.cancel();
    this.pdf?.destroy();
  }

  go(p: number): void {
    if (p < 1 || (this.numPages() && p > this.numPages())) return;
    this.page.set(p);
    this.pageChange.emit(p);
    this.render();
  }

  zoom(delta: number): void {
    this.zoomFactor = Math.min(3, Math.max(0.5, this.zoomFactor + delta));
    this.render();
  }

  download(): void {
    this.contracts.documentBlob(this.contractId(), this.documentId(), true).subscribe({
      next: (blob) => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = this.fileName();
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      },
      error: (e) => this.error.set(apiErrorMessage(e)),
    });
  }

  private load(contractId: number, docId: number, hasFile: boolean): void {
    this.loading.set(true);
    this.error.set('');
    this.pdf?.destroy();
    this.pdf = null;
    if (!hasFile) {
      this.contracts.documentPages(contractId, docId).subscribe({
        next: (pages) => {
          this.pagesText = pages;
          this.numPages.set(pages.length);
          this.loading.set(false);
          this.render();
        },
        error: (e) => {
          this.error.set(apiErrorMessage(e));
          this.loading.set(false);
        },
      });
      return;
    }
    this.contracts.documentBlob(contractId, docId).subscribe({
      next: async (blob) => {
        try {
          const data = new Uint8Array(await blob.arrayBuffer());
          this.pdf = await pdfjsLib.getDocument({ data, isEvalSupported: false }).promise;
          this.numPages.set(this.pdf.numPages);
          if (this.page() > this.pdf.numPages) this.page.set(1);
          this.loading.set(false);
          this.render();
        } catch {
          this.error.set('No se pudo abrir el PDF.');
          this.loading.set(false);
        }
      },
      error: (e) => {
        this.error.set(apiErrorMessage(e, 'No se pudo cargar el PDF.'));
        this.loading.set(false);
      },
    });
  }

  private async render(): Promise<void> {
    if (!this.viewReady) return;
    const quote = this.highlight();
    if (!this.hasFile()) {
      const pageText = this.pagesText.find((p) => p.page_number === this.page())?.text ?? '';
      const range = quote ? findQuote(pageText, quote) : null;
      this.notFound.set(!!quote && !range);
      this.textParts.set(
        range
          ? [
              { text: pageText.slice(0, range[0]), hl: false },
              { text: pageText.slice(range[0], range[1]), hl: true },
              { text: pageText.slice(range[1]), hl: false },
            ]
          : [{ text: pageText, hl: false }],
      );
      return;
    }
    if (!this.pdf) return;
    const canvas = this.canvasRef()?.nativeElement;
    const stage = this.stageRef()?.nativeElement;
    if (!canvas || !stage) return;

    this.renderTask?.cancel();
    const page = await this.pdf.getPage(this.page());
    const base = page.getViewport({ scale: 1 });
    const available = Math.max(300, stage.clientWidth - 24);
    const scale = (available / base.width) * this.zoomFactor;
    const viewport = page.getViewport({ scale });
    const ratio = window.devicePixelRatio || 1;

    canvas.width = Math.floor(viewport.width * ratio);
    canvas.height = Math.floor(viewport.height * ratio);
    this.cssWidth.set(viewport.width);
    this.cssHeight.set(viewport.height);
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    this.renderTask = page.render({ canvasContext: ctx, viewport });
    try {
      await this.renderTask.promise;
    } catch {
      return; // render cancelado
    }

    // Resaltado de la cita sobre el texto de la página.
    if (!quote) {
      this.rects.set([]);
      this.notFound.set(false);
      return;
    }
    const content = await page.getTextContent();
    const items = content.items.filter((i): i is TextItem => 'str' in i);
    let joined = '';
    const offsets: number[] = [];
    for (const item of items) {
      offsets.push(joined.length);
      joined += item.str + (item.hasEOL ? '\n' : ' ');
    }
    const range = findQuote(joined, quote);
    if (!range) {
      this.rects.set([]);
      this.notFound.set(true);
      return;
    }
    const rects: HighlightRect[] = [];
    items.forEach((item, idx) => {
      const start = offsets[idx];
      const end = start + item.str.length;
      if (end <= range[0] || start >= range[1] || !item.str.length) return;
      const tx = pdfjsLib.Util.transform(viewport.transform, item.transform);
      const fontHeight = Math.hypot(tx[2], tx[3]);
      const fullWidth = item.width * viewport.scale;
      const from = Math.max(0, range[0] - start) / item.str.length;
      const to = Math.min(item.str.length, range[1] - start) / item.str.length;
      rects.push({ left: tx[4] + fullWidth * from, top: tx[5] - fontHeight, width: Math.max(4, fullWidth * (to - from)), height: fontHeight * 1.2 });
    });
    this.rects.set(rects);
    this.notFound.set(false);
    // Lleva el resaltado a la vista.
    const first = rects[0];
    if (first) stage.scrollTo({ top: Math.max(0, first.top - 80), behavior: 'smooth' });
  }
}
