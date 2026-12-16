import { useState, type ReactNode } from 'react';
import { AlertTriangle, Check, CircleDashed, Lock, Minus, RotateCw, X, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Badge, ProBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Slider, Switch } from '@/components/ui/controls';
import { useStore } from '@/hooks/useStore';
import { navigate } from '@/hooks/useRoute';
import type { Draft } from '@/hooks/useDraft';
import type { ImageStatus } from '@/types';

export const STATUS: Record<ImageStatus, { label: string; icon: LucideIcon; variant: 'default' | 'outline' | 'danger' | 'secondary' }> = {
  optimized: { label: 'Optimized', icon: Check, variant: 'default' },
  pending: { label: 'Pending', icon: CircleDashed, variant: 'outline' },
  failed: { label: 'Failed', icon: X, variant: 'danger' },
  skipped: { label: 'Skipped', icon: Minus, variant: 'secondary' },
};

export function StatusBadge({ status }: { status: ImageStatus }) {
  const s = STATUS[status];
  return <Badge variant={s.variant}><s.icon />{s.label}</Badge>;
}

export function Empty({ icon: Icon, title, text, action }: { icon: LucideIcon; title: string; text?: ReactNode; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center px-6 py-12 text-center">
      <Icon className="size-6 text-muted-foreground" strokeWidth={1.5} />
      <p className="mt-3 text-sm font-medium">{title}</p>
      {text && <p className="mt-1 max-w-sm text-[13px] text-muted-foreground">{text}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}

export function ErrorState({ message, retry }: { message: string; retry?: () => void }) {
  return <Empty icon={AlertTriangle} title="This could not be loaded" text={message} action={retry && <Button variant="outline" size="sm" onClick={retry}><RotateCw />Try again</Button>} />;
}

/** One setting: text on the left, control on the right. */
export function Row({ label, help, children, htmlFor, stack }: { label: ReactNode; help?: ReactNode; children?: ReactNode; htmlFor?: string; stack?: boolean }) {
  return (
    <div className={cn('flex gap-x-8 gap-y-3 border-b px-5 py-4 last:border-b-0', stack ? 'flex-col' : 'flex-wrap items-center justify-between sm:flex-nowrap')}>
      <div className="min-w-0">
        <label htmlFor={htmlFor} className="text-sm font-medium">{label}</label>
        {help && <div className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{help}</div>}
      </div>
      {children && <div className={stack ? 'w-full' : 'shrink-0'}>{children}</div>}
    </div>
  );
}

export function SwitchRow({ label, help, checked, onChange, disabled }: { label: string; help?: ReactNode; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) {
  return (
    <div className="flex items-center justify-between gap-8 border-b px-5 py-4 last:border-b-0">
      <div className="min-w-0">
        <p className="text-sm font-medium">{label}</p>
        {help && <div className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{help}</div>}
      </div>
      <Switch aria-label={label} checked={checked} onCheckedChange={onChange} disabled={disabled} />
    </div>
  );
}

export function SliderRow({ label, help, value, onChange, min, max, unit = '', disabled }: { label: string; help?: ReactNode; value: number; onChange: (v: number) => void; min: number; max: number; unit?: string; disabled?: boolean }) {
  return (
    <Row label={label} help={help}>
      <div className="flex w-56 items-center gap-3">
        <Slider label={label} value={value} onChange={onChange} min={min} max={max} disabled={disabled} />
        <span className="tabular w-10 text-right text-sm font-medium">{value}{unit}</span>
      </div>
    </Row>
  );
}

export function NumberRow({ label, help, value, onChange, min = 0, max, unit, id, disabled }: { label: string; help?: ReactNode; value: number; onChange: (v: number) => void; min?: number; max: number; unit?: string; id: string; disabled?: boolean }) {
  const [text, setText] = useState<string | null>(null);
  return (
    <Row label={label} help={help} htmlFor={id}>
      <div className="flex items-center gap-2">
        <Input
          id={id}
          inputMode="numeric"
          className="tabular w-24 text-right"
          disabled={disabled}
          value={text ?? String(value)}
          onChange={(e) => {
            const t = e.target.value.replace(/\D/g, '');
            setText(t);
            if (t !== '' && +t >= min && +t <= max) onChange(+t);
          }}
          onBlur={() => {
            if (text) onChange(Math.min(max, Math.max(min, +text)));
            setText(null);
          }}
        />
        {unit && <span className="w-14 text-[13px] text-muted-foreground">{unit}</span>}
      </div>
    </Row>
  );
}

export function SaveBar({ draft, className }: { draft: Pick<Draft<object>, 'dirty' | 'saving' | 'save' | 'reset'>; className?: string }) {
  if (!draft.dirty) return null;
  return (
    <div className={cn('sticky bottom-4 z-20 mt-4 flex items-center justify-between gap-4 rounded-lg border bg-background py-2.5 pl-5 pr-2.5 shadow-lg', className)} role="region" aria-label="Unsaved changes">
      <p className="text-sm">You have unsaved changes</p>
      <div className="flex gap-2">
        <Button variant="ghost" size="sm" onClick={draft.reset}>Discard</Button>
        <Button size="sm" loading={draft.saving} onClick={() => void draft.save()}>Save changes</Button>
      </div>
    </div>
  );
}

/** Shown where PixelCraft Pro adds something. With Pro installed but locked it says why. */
export function ProNote({ title, text, className }: { title: string; text: string; className?: string }) {
  const { pro } = useStore();
  return (
    <Card className={cn('flex flex-wrap items-center justify-between gap-4 border-dashed bg-transparent px-5 py-4 shadow-none', className)}>
      <div className="min-w-0">
        <p className="flex items-center gap-2 text-sm font-medium">{title}<ProBadge className="text-muted-foreground" /></p>
        <p className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{text}</p>
      </div>
      <Button variant="outline" size="sm" onClick={() => navigate('membership')}>{pro ? <><Lock />Check membership</> : 'Compare plans'}</Button>
    </Card>
  );
}
