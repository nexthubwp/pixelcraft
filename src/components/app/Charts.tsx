import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Table2, BarChart3 } from 'lucide-react';
import { day as fmtDay } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';

export interface Point { day: string; value: number }

/** One measure per chart (never two scales on one axis), with a table view of the same numbers. */
export function DayChart({ title, total, points, format, empty }: { title: string; total: string; points: Point[]; format: (n: number) => string; empty: string }) {
  const [table, setTable] = useState(false);
  const has = points.some((p) => p.value > 0);
  return (
    <Card>
      <CardHeader
        title={title}
        description={<span className="tabular text-xl font-semibold tracking-tight text-foreground">{total}</span>}
        action={has && <Button variant="ghost" size="icon-sm" aria-label={table ? 'Show chart' : 'Show as table'} onClick={() => setTable(!table)}>{table ? <BarChart3 /> : <Table2 />}</Button>}
      />
      <CardContent className="pt-3">
        {!has ? (
          <p className="flex h-44 items-center justify-center text-[13px] text-muted-foreground">{empty}</p>
        ) : table ? (
          <div className="-mx-5 h-44 overflow-y-auto">
            <Table>
              <THead><TR><TH>Day</TH><TH className="text-right">{title}</TH></TR></THead>
              <tbody>{[...points].reverse().filter((p) => p.value > 0).map((p) => <TR key={p.day}><TD>{fmtDay(p.day)}</TD><TD className="tabular text-right">{format(p.value)}</TD></TR>)}</tbody>
            </Table>
          </div>
        ) : (
          <div className="h-44" role="img" aria-label={`${title}: ${total}`}>
            <ResponsiveContainer>
              <BarChart data={points} margin={{ top: 4, right: 0, bottom: 0, left: 0 }} barCategoryGap={2}>
                <CartesianGrid vertical={false} stroke="hsl(var(--border))" />
                <XAxis dataKey="day" tickFormatter={fmtDay} tickLine={false} axisLine={false} minTickGap={40} tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }} />
                <YAxis tickFormatter={(n: number) => format(n)} tickLine={false} axisLine={false} width={58} tickCount={4} allowDecimals={false} tick={{ fontSize: 11, fill: 'hsl(var(--muted-foreground))' }} />
                <Tooltip
                  cursor={{ fill: 'hsl(var(--secondary))' }}
                  isAnimationActive={false}
                  content={({ active, payload }) => active && payload?.length ? (
                    <div className="rounded-md border bg-background px-3 py-2 text-xs shadow-lg"><p className="text-muted-foreground">{fmtDay(payload[0].payload.day)}</p><p className="tabular mt-0.5 font-medium">{format(payload[0].value as number)}</p></div>
                  ) : null}
                />
                <Bar dataKey="value" fill="hsl(var(--primary))" radius={[4, 4, 0, 0]} maxBarSize={24} isAnimationActive={false} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
