import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, useForm } from '@inertiajs/react';
import { GitBranch, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type LoginForm = { email: string; password: string; remember: boolean };

// Akun demo dari DatabaseSeeder (data sintetis, hanya untuk lingkungan lokal/demo).
const demo = [
    ['mt@eoip.test', 'Management Trainee', 'Skenario utama: impor Excel'],
    ['area@eoip.test', 'Area Manager', 'Area Bandung Raya'],
    ['director@eoip.test', 'Director', 'Approval laporan'],
    ['store@eoip.test', 'Store Manager', 'Hanya toko ST-101'],
    ['superadmin@eoip.test', 'Super Administrator', 'Akses penuh'],
    ['auditor@eoip.test', 'Auditor', 'Baca + audit log'],
];

export default function Login({ status }: { status?: string; canResetPassword: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm & Record<string, string | boolean>>({ email: '', password: '', remember: false });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), { onFinish: () => reset('password') });
    };

    return (
        <div className="bg-background grid min-h-svh lg:grid-cols-[1fr_1.1fr]">
            <Head title="Masuk" />
            <div className="flex flex-col justify-center px-6 py-10 sm:px-12">
                <div className="mx-auto w-full max-w-sm">
                    <div className="mb-8 flex items-center gap-2.5">
                        <div className="bg-primary flex size-9 items-center justify-center rounded text-white">
                            <GitBranch className="size-5" />
                        </div>
                        <div className="leading-tight">
                            <div className="font-semibold">Enterprise Operations Intelligence Platform</div>
                            <div className="text-muted-foreground text-xs">PT Sentra Ritel Nusantara (fiktif)</div>
                        </div>
                    </div>
                    <h1 className="text-xl font-semibold">Masuk</h1>
                    <p className="text-muted-foreground mb-6 text-sm">Gunakan akun perusahaan Anda. Akun dibuat oleh IT Administrator.</p>
                    {status && <div className="mb-4 text-sm font-medium text-green-700">{status}</div>}
                    <form className="grid gap-4" onSubmit={submit}>
                        <div className="grid gap-1.5">
                            <Label htmlFor="email">Email</Label>
                            <Input id="email" type="email" required autoFocus autoComplete="username" value={data.email} onChange={(e) => setData('email', e.target.value)} placeholder="nama@perusahaan.co.id" />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="password">Kata sandi</Label>
                            <Input id="password" type="password" required autoComplete="current-password" value={data.password} onChange={(e) => setData('password', e.target.value)} />
                            <InputError message={errors.password} />
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox id="remember" checked={data.remember} onCheckedChange={(v) => setData('remember', v === true)} />
                            Ingat saya di perangkat ini
                        </label>
                        <Button type="submit" className="w-full" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            Masuk
                        </Button>
                    </form>
                </div>
            </div>
            <div className="bg-sidebar text-sidebar-foreground hidden flex-col justify-center px-12 lg:flex">
                <div className="max-w-md">
                    <h2 className="text-lg font-semibold text-white">Akun demo</h2>
                    <p className="mb-4 text-sm">Lingkungan demo dengan data sintetis. Semua akun memakai kata sandi yang tercatat di README proyek. Klik untuk mengisi email.</p>
                    <ul className="divide-sidebar-border divide-y rounded border border-[var(--sidebar-border)]">
                        {demo.map(([email, role, note]) => (
                            <li key={email}>
                                <button type="button" onClick={() => setData('email', email)} className="hover:bg-sidebar-accent flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm">
                                    <span>
                                        <span className="block font-medium text-white">{role}</span>
                                        <span className="text-xs">{note}</span>
                                    </span>
                                    <span className="font-mono text-xs">{email}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </div>
    );
}
