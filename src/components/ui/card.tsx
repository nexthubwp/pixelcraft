import * as React from 'react';
import { cn } from '@/lib/utils';

type Div = React.HTMLAttributes<HTMLDivElement>;

export const Card = ({ className, ...p }: Div) => <section className={cn('rounded-lg border bg-card text-card-foreground shadow-card', className)} {...p} />;

export function CardHeader({ title, description, action, className }: { title: React.ReactNode; description?: React.ReactNode; action?: React.ReactNode; className?: string }) {
  return (
    <div className={cn('flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-5 pt-4', className)}>
      <div className="min-w-0">
        <h2 className="text-[15px] font-semibold tracking-tight">{title}</h2>
        {description && <p className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{description}</p>}
      </div>
      {action}
    </div>
  );
}

export const CardContent = ({ className, ...p }: Div) => <div className={cn('p-5', className)} {...p} />;
