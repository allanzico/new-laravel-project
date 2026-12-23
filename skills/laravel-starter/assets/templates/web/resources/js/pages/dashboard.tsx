import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Pages, Panel, type Page } from '@/components/workspace';

type Props={
    files: Page<{id:number;name:string;bytes:number}>;
    messages: {id:string;data:{message:string};read_at:string|null}[];
    admin:boolean; canAdmin:boolean; unread:number;
};

export default function Dashboard({files,messages,unread,admin,canAdmin}:Props) {
    const { auth }=usePage().props;
    return <div className="mx-auto w-full max-w-6xl space-y-7 px-5 py-9 sm:px-10">
        <Head title="Workspace" />
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div><p className="mb-2 text-sm text-muted-foreground">Workspace</p><h1 className="text-3xl font-semibold tracking-tight">Welcome, {auth.user.name}</h1></div>
            {canAdmin && <Button asChild><Link href="/admin">Administration</Link></Button>}
        </div>
        {admin && !canAdmin && <div className="rounded-xl border bg-muted p-5 text-sm">
            Administration requires two-factor verification. <Link className="font-semibold underline" href="/settings/security">Review security settings</Link> and sign in with your authenticator.
        </div>}
        <div className="grid items-start gap-6 lg:grid-cols-[3fr_2fr]">
            <Panel title={'Private files · '+files.total}>
                <Form action="/files" method="post" resetOnSuccess className="space-y-2">
                    {({processing,errors})=><><div className="flex gap-2"><Input aria-label="Select file" type="file" name="file" accept=".pdf,.png,.jpg,.jpeg,.txt" required />
                        <Button type="submit" disabled={processing}>Upload</Button></div>
                        <InputError message={errors.file} /></>}
                </Form>
                <p className="text-sm text-muted-foreground">PDF, PNG, JPEG or text · Maximum 10 MB</p>
                {!files.data.length && <p className="rounded-lg border border-dashed py-10 text-center text-sm text-muted-foreground">Your uploads will appear here.</p>}
                {files.data.map(f=><div key={f.id} className="flex items-center gap-3 border-t pt-3">
                    <FileText size={17}/><a href={'/files/'+f.id} className="flex-1 truncate text-sm hover:underline">{f.name}</a>
                    <span className="text-xs text-muted-foreground">{Math.ceil(f.bytes/1024)} KB</span>
                    <Button size="icon" variant="ghost" aria-label={'Delete '+f.name} onClick={()=>{if(window.confirm('Delete '+f.name+'?')) router.delete('/files/'+f.id)}}><Trash2 /></Button>
                </div>)}
                <Pages page={files} />
            </Panel>
            <Panel title={'Inbox · '+unread+' unread'}>
                {unread>0 && <Button variant="outline" size="sm" onClick={()=>router.patch('/inbox/all')}>Mark all read</Button>}
                {!messages.length && <p className="text-sm text-muted-foreground">No updates yet.</p>}
                {messages.map(m=><div key={m.id} className="space-y-1 border-t pt-3 text-sm">
                    <p className={m.read_at?'text-muted-foreground':'font-medium'}>{m.data.message}</p>
                    {!m.read_at && <button className="underline" onClick={()=>router.patch('/inbox/'+m.id)}>Mark read</button>}
                </div>)}
            </Panel>
        </div>
    </div>;
}
Dashboard.layout={breadcrumbs:[{title:'Workspace',href:'/dashboard'}]};
