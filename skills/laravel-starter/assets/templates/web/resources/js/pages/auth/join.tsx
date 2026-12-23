import { Form, Head } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

export default function Join({ token }: { token: string }) {
    return <>
        <Head title="Accept invitation" />
        <Form action={'/join/'+token} method="post" className="grid gap-5">
            {({processing,errors})=><>
                <Label htmlFor="name">Your name</Label>
                <Input name="name" id="name" required autoComplete="name" />
                <InputError message={errors.name} />
                <Label htmlFor="password">Password</Label>
                <Input name="password" id="password" required type="password" minLength={12} autoComplete="new-password" />
                <InputError message={errors.password} />
                <Label htmlFor="confirm">Confirm password</Label>
                <Input name="password_confirmation" id="confirm" required type="password" minLength={12} autoComplete="new-password" />
                <Button type="submit" disabled={processing}>Accept invitation</Button>
            </>}
        </Form>
    </>;
}
Join.layout={title:'Join your workspace',description:'Choose a password with at least 12 characters.'};
