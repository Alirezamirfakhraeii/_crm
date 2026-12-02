import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="تأیید رمز عبور" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="password">رمز عبور</Label>

                            <PasswordInput
                                id="password"
                                name="password"
                                dir="ltr"
                                autoComplete="current-password"
                                autoFocus
                                required
                            />

                            <InputError message={errors.password} />
                        </div>

                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-12 w-full bg-asa-primary text-white hover:bg-asa-primary-hover"
                        >
                            {processing && <Spinner />}
                            تأیید رمز عبور
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'تأیید هویت',
    description: 'برای ادامه، لطفاً رمز عبور حساب خود را وارد کنید.',
};
