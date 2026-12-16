import * as React from 'react';
import * as Sw from '@radix-ui/react-switch';
import * as Se from '@radix-ui/react-select';
import * as Sl from '@radix-ui/react-slider';
import * as Pr from '@radix-ui/react-progress';
import * as Tb from '@radix-ui/react-tabs';
import * as Tt from '@radix-ui/react-tooltip';
import { Check, ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import { portal } from './portal';

export const Switch = React.forwardRef<HTMLButtonElement, React.ComponentPropsWithoutRef<typeof Sw.Root>>(({ className, ...p }, ref) => (
  <Sw.Root ref={ref} className={cn('inline-flex h-5 w-9 shrink-0 items-center rounded-full bg-input transition-colors disabled:opacity-50 data-[state=checked]:bg-primary', className)} {...p}>
    <Sw.Thumb className="block size-4 translate-x-0.5 rounded-full bg-white shadow transition-transform data-[state=checked]:translate-x-[18px]" />
  </Sw.Root>
));
Switch.displayName = 'Switch';

const field = 'rounded-md border border-input bg-background px-3 text-sm placeholder:text-muted-foreground disabled:opacity-50';

export const Input = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement>>(({ className, ...p }, ref) => <input ref={ref} className={cn(field, 'h-9 w-full', className)} {...p} />);
Input.displayName = 'Input';

export const Textarea = React.forwardRef<HTMLTextAreaElement, React.TextareaHTMLAttributes<HTMLTextAreaElement>>(({ className, ...p }, ref) => <textarea ref={ref} className={cn(field, 'min-h-20 w-full py-2 leading-relaxed', className)} {...p} />);
Textarea.displayName = 'Textarea';

export interface Option { value: string; label: string; disabled?: boolean }

export function Select({ value, onChange, options, className, label, id, disabled }: { value: string; onChange: (v: string) => void; options: Option[]; className?: string; label?: string; id?: string; disabled?: boolean }) {
  return (
    <Se.Root value={value} onValueChange={onChange} disabled={disabled}>
      <Se.Trigger id={id} aria-label={label} className={cn(field, 'flex h-9 items-center justify-between gap-2', className)}>
        <Se.Value />
        <Se.Icon><ChevronDown className="size-4 text-muted-foreground" /></Se.Icon>
      </Se.Trigger>
      <Se.Portal container={portal()}>
        <Se.Content position="popper" sideOffset={4} className="z-[100002] max-h-72 min-w-[var(--radix-select-trigger-width)] overflow-hidden rounded-md border bg-background p-1 shadow-lg">
          <Se.Viewport>
            {options.map((o) => (
              <Se.Item key={o.value} value={o.value} disabled={o.disabled} className="flex cursor-pointer items-center justify-between gap-4 rounded px-2 py-1.5 text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[disabled]:opacity-50">
                <Se.ItemText>{o.label}</Se.ItemText>
                <Se.ItemIndicator><Check className="size-4" /></Se.ItemIndicator>
              </Se.Item>
            ))}
          </Se.Viewport>
        </Se.Content>
      </Se.Portal>
    </Se.Root>
  );
}

export function Slider({ value, onChange, min, max, step = 1, label, disabled }: { value: number; onChange: (v: number) => void; min: number; max: number; step?: number; label: string; disabled?: boolean }) {
  return (
    <Sl.Root value={[value]} onValueChange={([v]) => onChange(v)} min={min} max={max} step={step} disabled={disabled} className="relative flex h-5 w-full touch-none select-none items-center data-[disabled]:opacity-50">
      <Sl.Track className="relative h-1.5 grow rounded-full bg-input"><Sl.Range className="absolute h-full rounded-full bg-primary" /></Sl.Track>
      <Sl.Thumb aria-label={label} className="block size-4 rounded-full border-2 border-primary bg-background shadow" />
    </Sl.Root>
  );
}

export function Progress({ value, className, label = 'Progress' }: { value: number; className?: string; label?: string }) {
  return (
    <Pr.Root value={Math.min(100, value)} aria-label={label} className={cn('h-2 w-full overflow-hidden rounded-full bg-secondary', className)}>
      <Pr.Indicator className="h-full rounded-full bg-primary transition-[width] duration-500" style={{ width: `${Math.min(100, value)}%` }} />
    </Pr.Root>
  );
}

export const Tabs = Tb.Root;
export const TabsContent = ({ className, ...p }: React.ComponentPropsWithoutRef<typeof Tb.Content>) => <Tb.Content className={cn('focus-visible:outline-none', className)} {...p} />;
export function TabsList({ items, label }: { items: { value: string; label: React.ReactNode }[]; label: string }) {
  return (
    <Tb.List aria-label={label} className="-mx-4 flex gap-5 overflow-x-auto border-b px-4 sm:mx-0 sm:px-0">
      {items.map((i) => (
        <Tb.Trigger key={i.value} value={i.value} className="-mb-px inline-flex items-center gap-1.5 whitespace-nowrap border-b-2 border-transparent py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground data-[state=active]:border-primary data-[state=active]:text-foreground">{i.label}</Tb.Trigger>
      ))}
    </Tb.List>
  );
}

export const TooltipProvider = Tt.Provider;
export function Tooltip({ text, children, side = 'top' }: { text: React.ReactNode; children: React.ReactNode; side?: 'top' | 'right' | 'bottom' }) {
  return (
    <Tt.Root>
      <Tt.Trigger asChild>{children}</Tt.Trigger>
      <Tt.Portal container={portal()}>
        <Tt.Content side={side} sideOffset={6} className="z-[100003] max-w-64 rounded-md bg-primary px-2.5 py-1.5 text-xs text-primary-foreground shadow-lg">{text}</Tt.Content>
      </Tt.Portal>
    </Tt.Root>
  );
}

export const Skeleton = ({ className }: { className?: string }) => <div className={cn('animate-pulse rounded-md bg-secondary', className)} />;
