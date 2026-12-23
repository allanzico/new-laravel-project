import { Form, Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { Pages, Panel, type Page } from '@/components/workspace';

type Props={
    users:Page<{id:number; name:string;email:string;suspended:boolean;is_admin:boolean}>;
    invites:{id:number;email:string;expires_at:string}[];
    events:Page<{id:number;actor_id:number|null;action:string;outcome:string;subject:string|null;created_at:string}>;
    expiry:number;retention:number;
};

export default function Admin({users,invites,events,expiry,retention}:Props) {
    return <div className="mx-auto w-full max-w-6xl space-y-7 px-5 py-9 sm:px-10">
        <Head title="Administration" />
        <h1 className="text-3xl font-semibold tracking-tight">Administration</h1>
        <div className="grid items-start gap-6 xl:grid-cols-2">
            <Panel title={'Members · '+users.total}>
                {users.data.map(u=><div className="flex flex-wrap items-center justify-between gap-3 border-b pb-3 text-sm" key={u.id}>
                    <div><div className="font-medium">{u.name} · #{u.id}</div><div className="break-all text-muted-foreground">{u.email}</div></div>
                    {u.is_admin ? <span>Administrator</span>:<Button size="sm" variant="outline" onClick={()=>router.patch('/admin/users/'+u.id,{suspended:!u.suspended})}>{u.suspended?'Activate':'Suspend'}</Button>}
                </div>)}
                <Pages page={users} />
            </Panel>
            <Panel title="Invitations">
                <Form method="post" action="/admin/invitations" resetOnSuccess>
                    {({errors, processing})=><><div className="flex gap-2"><Input name="email" aria-label="Email" type="email" placeholder="name@example.com" required/>
                        <Button disabled={processing}>Invite</Button></div><InputError message={errors.email}/></>}
                </Form>
                <p className="text-sm text-muted-foreground">Links expire after {expiry} hours. Resending replaces the previous link.</p>
                {invites.map(i=><div key={i.id} className="flex flex-wrap items-center gap-2 border-t pt-3 text-sm">
                    <span className="flex-1 break-all">{i.email}</span>
                    <Button size="sm" variant="outline" onClick={()=>router.post('/admin/invitations',{email:i.email})}>Resend</Button>
                    <Button size="sm" variant="ghost" onClick={()=>router.delete('/admin/invitations/'+i.id)}>Revoke</Button>
                </div>)}
            </Panel>
        </div>
        <Panel title="Audit history">
            <Form action="/admin" method="get" className="flex flex-wrap gap-2 sm:flex-nowrap">
                <Input aria-label="Action" name="action" placeholder="Action" />
                <Input aria-label="Actor" name="actor" type="number" placeholder="User ID" />
                <Input aria-label="Since" name="from" type="date" />
                <Button variant="outline">Filter</Button>
            </Form>
            <div className="overflow-auto"><table className="w-full text-left text-sm">
                <thead><tr>{['Time (UTC)','User','Action','Subject','Outcome'].map(label=><th className="py-2 pr-6 font-medium text-muted-foreground" key={label}>{label}</th>)}</tr></thead>
                <tbody>{events.data.map(e=><tr key={e.id} className="border-t">{[e.created_at,e.actor_id??'System',e.action,e.subject??'—',e.outcome].map((v,n)=><td key={n} className="py-3 pr-6 whitespace-nowrap">{v}</td>)}</tr>)}</tbody>
            </table></div>
            <Pages page={events} />
            <p className="text-sm text-muted-foreground">Retention is set to {retention} days.</p>
        </Panel>
    </div>;
}
Admin.layout={breadcrumbs:[{title:'Workspace',href:'/dashboard'},{title:'Administration',href:'/admin'}]};
