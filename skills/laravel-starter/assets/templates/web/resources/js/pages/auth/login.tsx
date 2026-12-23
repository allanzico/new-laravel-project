import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ShieldCheck } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function Login({ status, canResetPassword }: { status?: string; canResetPassword: boolean }) {
    const { name } = usePage().props;
    return (
        <main className="min-h-svh bg-[#f7f8f6] p-5 text-zinc-900 sm:p-8 lg:grid lg:grid-cols-[1fr_1.12fr] lg:gap-10 dark:bg-zinc-950 dark:text-zinc-100">
            <Head title="Sign in" />
            <aside className="relative isolate hidden overflow-hidden rounded-3xl bg-[#102e2a] p-11 text-white lg:flex lg:flex-col lg:justify-between">
                <svg className="absolute inset-0 -z-10 h-full w-full [mask-image:linear-gradient(black_45%,transparent_78%)]" viewBox="0 0 640 880" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                    <defs>
                        <linearGradient id="tide" x1="0" x2="1" y1="0" y2="1">
                            <stop stopColor="#d2ffa4" /><stop offset="1" stopColor="#108673" />
                        </linearGradient>
                    </defs>
                    {Array.from({ length: 42 }, (_, i) => <path key={i} d={['M-80', 245+i*6, 'C150', 695+i*6, '410', -12+i*14, '740', 182+i*10].join(' ')} fill="none" stroke="url(#tide)" strokeWidth="2" opacity={0.96-i/54} />)}
                </svg>
                <div className="flex items-center gap-3 text-xl font-semibold tracking-tight"><ShieldCheck className="text-lime-200" />{name}</div>
                <div><p className="text-xs font-medium tracking-[0.2em] text-lime-200 uppercase">Private workspace</p>
                    <p className="mt-4 max-w-sm text-5xl leading-[1.07] font-medium tracking-tight">Your files and updates in one place.</p></div>
            </aside>
            <section className="mx-auto flex min-h-[85svh] w-full max-w-[390px] flex-col justify-center">
                <p className="mb-10 flex items-center gap-2 font-semibold lg:hidden"><ShieldCheck />{name}</p>
                <h1 className="text-4xl font-semibold tracking-tight">Welcome back</h1>
                <p className="mt-3 mb-8 text-muted-foreground">Sign in to {name} with your email and password.</p>
                {status && <p role="status" className="mb-4 text-sm text-emerald-700 dark:text-emerald-300">{status}</p>}
                <Form action="/login" method="post" resetOnSuccess={['password']} className="space-y-5">
                    {({errors,processing})=><>
                        <div className="grid gap-2"><Label htmlFor="email">Email address</Label>
                            <Input className="h-11 bg-background" id="email" name="email" type="email" autoComplete="email" required placeholder="you@example.com" />
                            <InputError message={errors.email} /></div>
                        <div className="grid gap-2"><div className="flex items-center justify-between"><Label htmlFor="password">Password</Label>
                            {canResetPassword && <Link className="text-sm underline-offset-4 hover:underline" href="/forgot-password">Forgot password?</Link>}</div>
                            <PasswordInput className="h-11 bg-background" id="password" name="password" autoComplete="current-password" required />
                            <InputError message={errors.password} /></div>
                        <Button type="submit" className="h-11 w-full bg-[#164b41] text-white hover:bg-[#103b33]" disabled={processing}>Sign in <ArrowRight /></Button>
                    </>}
                </Form>
                <p className="mt-8 border-t pt-5 text-sm text-muted-foreground">New here? Open the invitation in your email to set up your account.</p>
            </section>
        </main>
    );
}
