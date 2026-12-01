-- Isolated prototype: approved, published screen configuration only.
-- Run on a separate test project, never on a production database.
begin;
create table if not exists public.pilot_screens(
 id text primary key check (id ~ '^[a-z0-9_-]{1,32}$'),
 name text not null,
 published boolean not null default false,
 config jsonb not null default '{}'::jsonb,
 revision bigint not null default 1,
 updated_at timestamptz not null default now()
);
alter table public.pilot_screens enable row level security;
revoke all on public.pilot_screens from anon, authenticated;
grant select on public.pilot_screens to anon, authenticated;
drop policy if exists pilot_public_read on public.pilot_screens;
create policy pilot_public_read on public.pilot_screens for select to anon,authenticated using (published=true);
insert into public.pilot_screens(id,name,published,config) values ('demo','Testovací obrazovka',true,'{"title":"Čichnova Screens – test","body":"Pouze syntetická data. Nejde o produkční systém."}') on conflict(id) do nothing;
commit;
