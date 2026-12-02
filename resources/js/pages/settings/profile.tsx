import { Form, Head, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile() {
    const { auth } = usePage<PageProps>().props;

    return (
        <>
            <Head title="تنظیمات پروفایل" />

            <h1 className="sr-only">تنظیمات پروفایل</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="اطلاعات حساب کاربری"
                    description="اطلاعات شخصی حساب خود را مدیریت کنید."
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors, recentlySuccessful }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">نام و نام خانوادگی</Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                />

                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">آدرس ایمیل</Label>

                                <Input
                                    id="email"
                                    type="email"
                                    dir="ltr"
                                    className="mt-1 block w-full text-left"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="email"
                                />

                                <InputError message={errors.email} />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    {processing
                                        ? 'در حال ذخیره...'
                                        : 'ذخیره تغییرات'}
                                </Button>

                                {recentlySuccessful && (
                                    <p
                                        role="status"
                                        className="text-sm text-green-600"
                                    >
                                        تغییرات ذخیره شد.
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'تنظیمات پروفایل',
            href: edit(),
        },
    ],
};
