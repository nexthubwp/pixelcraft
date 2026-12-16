export interface Settings {
  replace_consent: '' | 'replace' | 'backup';
  auto_optimize: boolean; mode: 'lossless' | 'lossy'; jpeg_quality: number; webp_input_quality: number; png_lossy: boolean;
  formats: string[]; optimize_thumbnails: boolean;
  webp_enabled: boolean; webp_auto: boolean; webp_quality: number; webp_delivery: boolean;
  lazy_enabled: boolean; lazy_iframes: boolean; lazy_exclude: string[]; lazy_skip_logo: boolean; lazy_skip_featured: boolean;
  resize_enabled: boolean; resize_width: number; resize_height: number; resize_skip_below: number;
  batch_size: number; background: boolean; time_limit: number; max_megapixels: number;
  sanitize_svg: boolean; log_days: number; delete_data: boolean;
}

export interface Stats {
  total: number; optimized: number; skipped: number; failed: number; pending: number; percent: number;
  original_size: number; optimized_size: number; saved: number; saved_percent: number;
  webp: number; avif: number; webp_size: number; avif_size: number; webp_source: number; avif_source: number;
}

export interface Day { day: string; optimized: number; saved: number; webp: number; avif: number; failed: number; restored: number }

export type ImageStatus = 'optimized' | 'pending' | 'failed' | 'skipped';

export interface ImageItem {
  id: number; title: string; filename: string; thumb: string; edit: string; mime: string; width: number; height: number; date: string;
  status: ImageStatus; original_size: number; optimized_size: number; saved: number; ratio: number; mode: string;
  webp: string; webp_size: number; avif: string; avif_size: number; backup: boolean; message: string; optimized_at: string | null;
  files?: { name: string; size: string; before: number; after: number; webp: number | null; avif: number | null }[];
}

export interface Job {
  id: number; type: string; label: string; source: string; status: 'running' | 'paused' | 'completed' | 'cancelled';
  total: number; done: number; failed: number; skipped: number; processed: number; remaining: number; percent: number; saved: number;
  message: string; created_at: string; finished_at: string | null;
}

export interface Jobs { open: Job[]; last: Job | null; counts: Record<string, number>; stats: Stats }
export interface Check { id: string; label: string; state: 'ok' | 'warn' | 'bad'; value: string; help: string }
export interface System { checks: Check[]; webp: boolean; avif: boolean; imagick: boolean; gd: boolean; server: string; cron: string | null }
export interface Notice { id: string; level: 'info' | 'warning' | 'error'; text: string; link: string }

export interface Membership {
  state: string; access: boolean; message: string; detail: string; plan: string; status: string; customer: string; interval: string; cancelling: boolean;
  period_end: string | null; verified_at: string | null; checked_at: string | null; outage: boolean; grace_until: string | null;
  connection: string; connect_url: string; hub_url: string; manage_url: string; docs_url: string; support_url: string;
}

export interface ProState { version: string; access: boolean; membership: Membership; settings: Record<string, unknown>; docs: string }

export interface AppData {
  rest: string; nonce: string; version: string; assets: string; docs: string; site: string; user: string;
  settings: Settings; upgrade: string; pro: ProState | null;
}
