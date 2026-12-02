import { Form, Head } from '@inertiajs/react';
import {
    ChevronDown,
    Eye,
    EyeOff,
    LoaderCircle,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import { store } from '@/routes/login';

type Account = {
    username: string;
    name: string;
};

type Props = {
    accounts: Account[];
};

export default function Login({ accounts }: Props) {
    const [selected, setSelected] = useState('');
    const [showPassword, setShowPassword] = useState(false);

    return (
        <>
            <Head title="ورود به سامانه" />

            <main
                dir="rtl"
                lang="fa"
                className="flex min-h-dvh flex-col items-center justify-center bg-white px-4 py-6 font-sans text-asa-navy"
            >
                <section className="w-full max-w-[400px] rounded-2xl border border-asa-border bg-white p-7 sm:p-9">
                    <div className="mb-7 flex justify-center">
                        <img
                            src="/assets/images/brand/logo-asa.png"
                            alt="گالری آسا"
                            width={180}
                            height={51}
                            className="h-auto w-[180px] object-contain"
                        />
                    </div>

                    <div className="mb-6 space-y-3">
                        <h1 className="text-xl font-bold">ورود به سامانه</h1>

                        <p className="text-sm leading-7 text-asa-muted">
                            به سامانه جامع مدیریت گالری آسا خوش آمدید.
                        </p>
                    </div>

                    <Form
                        {...store.form()}
                        resetOnSuccess={['password']}
                        className="space-y-5"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="space-y-2">
                                    <label
                                        htmlFor="username"
                                        className="block text-sm font-medium"
                                    >
                                        نام کاربری
                                    </label>

                                    <div className="relative">
                                        <select
                                            id="username"
                                            name="username"
                                            value={selected}
                                            onChange={(event) => {
                                                setSelected(event.target.value);
                                                setShowPassword(false);
                                            }}
                                            required
                                            disabled={processing}
                                            className="h-12 w-full appearance-none rounded-lg border border-asa-border bg-white pr-4 pl-10 text-sm outline-none focus:border-asa-primary focus:ring-2 focus:ring-asa-primary/10"
                                        >
                                            <option value="" disabled>
                                                انتخاب حساب کاربری
                                            </option>

                                            {accounts.map((account) => (
                                                <option
                                                    key={account.username}
                                                    value={account.username}
                                                >
                                                    {account.username}
                                                </option>
                                            ))}
                                        </select>

                                        <ChevronDown
                                            size={18}
                                            className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-asa-muted"
                                        />
                                    </div>

                                    {accounts.length === 0 && (
                                        <p className="text-xs text-asa-muted">
                                            هیچ حساب کاربری فعالی یافت نشد.
                                        </p>
                                    )}

                                    {errors.username && (
                                        <p
                                            role="alert"
                                            className="text-xs text-asa-danger"
                                        >
                                            {errors.username}
                                        </p>
                                    )}
                                </div>

                                {selected && (
                                    <div className="space-y-2">
                                        <label
                                            htmlFor="password"
                                            className="block text-sm font-medium"
                                        >
                                            رمز عبور
                                        </label>

                                        <div className="relative">
                                            <input
                                                key={selected}
                                                id="password"
                                                name="password"
                                                type={
                                                    showPassword
                                                        ? 'text'
                                                        : 'password'
                                                }
                                                dir="ltr"
                                                autoComplete="current-password"
                                                autoFocus
                                                required
                                                disabled={processing}
                                                className="h-12 w-full rounded-lg border border-asa-border bg-white pr-12 pl-4 text-left text-sm outline-none focus:border-asa-primary focus:ring-2 focus:ring-asa-primary/10"
                                            />

                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowPassword(
                                                        !showPassword,
                                                    )
                                                }
                                                aria-label={
                                                    showPassword
                                                        ? 'مخفی کردن رمز عبور'
                                                        : 'نمایش رمز عبور'
                                                }
                                                className="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-asa-muted"
                                            >
                                                {showPassword ? (
                                                    <EyeOff size={19} />
                                                ) : (
                                                    <Eye size={19} />
                                                )}
                                            </button>
                                        </div>

                                        {errors.password && (
                                            <p
                                                role="alert"
                                                className="text-xs text-asa-danger"
                                            >
                                                {errors.password}
                                            </p>
                                        )}
                                    </div>
                                )}

                                <button
                                    type="submit"
                                    disabled={!selected || processing}
                                    data-test="login-button"
                                    className="flex h-12 w-full items-center justify-center gap-2 rounded-lg bg-asa-primary text-sm font-semibold text-white transition-colors hover:bg-asa-primary-hover disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {processing && (
                                        <LoaderCircle
                                            size={18}
                                            className="animate-spin"
                                        />
                                    )}

                                    {processing
                                        ? 'در حال ورود...'
                                        : 'ورود به سامانه'}
                                </button>
                            </>
                        )}
                    </Form>

                    <div className="mt-6 flex items-center justify-center gap-2 border-t border-asa-border pt-5 text-xs text-asa-muted">
                        <ShieldCheck size={16} />

                        <span>دسترسی ویژه کارکنان و مدیران مجاز</span>
                    </div>
                </section>

                <footer className="mt-5 text-center text-xs text-asa-muted">
                    <p dir="ltr">ASA CRM · Version 0.1.0</p>
                </footer>
            </main>
        </>
    );
}
