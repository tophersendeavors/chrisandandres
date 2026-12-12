-- Amazon affiliate discovery scaffolding for ChrisAndAndres.com.
-- Amazon API calls remain gated by written approvals, eligibility, and Edge Function secrets.

alter table public.chrisandandres_shop_products
  add column if not exists amazon_asin text,
  add column if not exists description_en text not null default '',
  add column if not exists description_es text not null default '',
  add column if not exists amazon_refreshed_at timestamptz,
  add column if not exists amazon_data_expires_at timestamptz;
create unique index if not exists chrisandandres_shop_products_amazon_asin_unique
  on public.chrisandandres_shop_products (amazon_asin) where amazon_asin is not null;
drop policy if exists ca_shop_products_public_read on public.chrisandandres_shop_products;
create policy ca_shop_products_public_read on public.chrisandandres_shop_products for select to anon, authenticated
using (((auth.jwt()->>'email'='chris@chrisandandres.com')) or (published and (amazon_asin is null or amazon_data_expires_at>now())));

create table if not exists public.chrisandandres_amazon_settings (
  id boolean primary key default true check(id), tracking_id text not null default 'chrisandandres-20',
  marketplace text not null default 'www.amazon.com', automatic_discovery boolean not null default false,
  automatic_publishing boolean not null default false, mobile_site_approval boolean not null default false,
  agent_data_use_approval boolean not null default false, api_eligibility_confirmed boolean not null default false,
  updated_at timestamptz not null default now(), updated_by text
);
insert into public.chrisandandres_amazon_settings(id) values(true) on conflict(id) do nothing;

create table if not exists public.chrisandandres_recipe_products (
  id uuid primary key default gen_random_uuid(), product_id uuid not null references public.chrisandandres_shop_products(id) on delete cascade,
  recipe_type text not null check(recipe_type in ('homepage','meal_plan','burger')), recipe_key text not null,
  recipe_title text not null, created_at timestamptz not null default now(), unique(product_id,recipe_type,recipe_key)
);
create index if not exists chrisandandres_recipe_products_recipe_idx on public.chrisandandres_recipe_products(recipe_type,recipe_key);
create table if not exists public.chrisandandres_amazon_discovery_jobs (
  id uuid primary key default gen_random_uuid(), job_type text not null check(job_type in ('scan_all','recipe','refresh')),
  recipe_type text, recipe_key text, recipe_title text, status text not null default 'queued'
    check(status in ('queued','running','completed','blocked','failed')), result_count integer not null default 0,
  error_message text, requested_by text, created_at timestamptz not null default now(), finished_at timestamptz
);
create index if not exists chrisandandres_amazon_jobs_created_idx on public.chrisandandres_amazon_discovery_jobs(created_at desc);
create table if not exists public.chrisandandres_amazon_candidates (
  id uuid primary key default gen_random_uuid(), asin text not null,
  recipe_type text not null check(recipe_type in ('homepage','meal_plan','burger')), recipe_key text not null,
  recipe_title text not null, status text not null default 'review' check(status in ('review','imported','dismissed')),
  created_at timestamptz not null default now(), updated_at timestamptz not null default now(),
  unique(asin,recipe_type,recipe_key)
);
create table if not exists public.chrisandandres_amazon_events (
  id uuid primary key default gen_random_uuid(), job_id uuid references public.chrisandandres_amazon_discovery_jobs(id) on delete set null,
  event_type text not null, message text not null default '', metadata jsonb not null default '{}'::jsonb,
  created_at timestamptz not null default now()
);
create index if not exists chrisandandres_amazon_events_created_idx on public.chrisandandres_amazon_events(created_at desc);
create table if not exists public.chrisandandres_amazon_worker_key (
  id boolean primary key default true check(id), token uuid not null default gen_random_uuid()
);
insert into public.chrisandandres_amazon_worker_key(id) values(true) on conflict(id) do nothing;

alter table public.chrisandandres_amazon_settings enable row level security;
alter table public.chrisandandres_recipe_products enable row level security;
alter table public.chrisandandres_amazon_discovery_jobs enable row level security;
alter table public.chrisandandres_amazon_candidates enable row level security;
alter table public.chrisandandres_amazon_events enable row level security;
alter table public.chrisandandres_amazon_worker_key enable row level security;
revoke all on public.chrisandandres_amazon_worker_key from anon,authenticated,public;
drop policy if exists ca_amazon_admin_only on public.chrisandandres_amazon_settings;
create policy ca_amazon_admin_only on public.chrisandandres_amazon_settings for all to authenticated
using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_recipe_products_public_published on public.chrisandandres_recipe_products;
create policy ca_recipe_products_public_published on public.chrisandandres_recipe_products for select to anon,authenticated
using(exists(select 1 from public.chrisandandres_shop_products p where p.id=product_id and p.published=true));
drop policy if exists ca_recipe_products_admin_manage on public.chrisandandres_recipe_products;
create policy ca_recipe_products_admin_manage on public.chrisandandres_recipe_products for all to authenticated
using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_amazon_jobs_admin on public.chrisandandres_amazon_discovery_jobs;
create policy ca_amazon_jobs_admin on public.chrisandandres_amazon_discovery_jobs for all to authenticated
using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_amazon_candidates_admin on public.chrisandandres_amazon_candidates;
create policy ca_amazon_candidates_admin on public.chrisandandres_amazon_candidates for all to authenticated
using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_amazon_events_admin on public.chrisandandres_amazon_events;
create policy ca_amazon_events_admin on public.chrisandandres_amazon_events for all to authenticated
using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');

create or replace function public.ca_queue_amazon_recipe_discovery()
returns trigger language plpgsql security definer set search_path=public,pg_temp as $$
declare is_published boolean:=false; recipe_label text; recipe_identifier text; kind text;
begin
  if tg_table_name='chrisandandres_burgers' then
    is_published:=new.status='published' and new.recipe_published;
    if tg_op='UPDATE' then is_published:=is_published and (old.status is distinct from new.status or old.recipe_published is distinct from new.recipe_published); end if;
    recipe_label:=new.burger_name; recipe_identifier:=new.id::text; kind:='burger';
    if is_published and jsonb_array_length(coalesce(new.instructions,'[]'::jsonb))=0 then is_published:=false; end if;
  else
    is_published:=new.status='published' and (tg_op='INSERT' or old.status is distinct from new.status or old.plan is distinct from new.plan);
    recipe_label:=coalesce(new.plan->>'title','Weekly menu '||new.week_start::text); recipe_identifier:=new.week_start::text; kind:='meal_plan';
  end if;
  if is_published then
    insert into public.chrisandandres_amazon_discovery_jobs(job_type,recipe_type,recipe_key,recipe_title,status)
    select 'recipe',kind,recipe_identifier,recipe_label,'queued'
    where exists(select 1 from public.chrisandandres_amazon_settings s where s.id=true and s.automatic_discovery and s.mobile_site_approval and s.agent_data_use_approval and s.api_eligibility_confirmed);
  end if;
  return new;
end $$;
drop trigger if exists ca_burger_queue_amazon_discovery on public.chrisandandres_burgers;
create trigger ca_burger_queue_amazon_discovery after insert or update of status,recipe_published,instructions on public.chrisandandres_burgers for each row execute function public.ca_queue_amazon_recipe_discovery();
drop trigger if exists ca_meal_plan_queue_amazon_discovery on public.chrisandandres_meal_plans;
create trigger ca_meal_plan_queue_amazon_discovery after insert or update of status,plan on public.chrisandandres_meal_plans for each row execute function public.ca_queue_amazon_recipe_discovery();

select cron.unschedule(jobid) from cron.job where jobname='chrisandandres-amazon-product-agent';
select cron.schedule('chrisandandres-amazon-product-agent','*/10 * * * *',$job$
 select net.http_post(
  url:='https://wvhnfnmndtnkjrhxfqbf.supabase.co/functions/v1/chrisandandres-amazon-products',
  headers:=jsonb_build_object('Content-Type','application/json','apikey','sb_publishable_aZzf01QkS8Tp1IGtKTtJVA_cZKwy-WW'),
  body:=jsonb_build_object('op','worker','worker_secret',(select token::text from public.chrisandandres_amazon_worker_key where id=true)),
  timeout_milliseconds:=120000
 );
$job$);
select cron.unschedule(jobid) from cron.job where jobname='chrisandandres-amazon-expiry-mark-stale';
select cron.schedule('chrisandandres-amazon-expiry-mark-stale','*/10 * * * *',$job$
 update public.chrisandandres_shop_products set published=false,featured=false,updated_at=now()
 where amazon_asin is not null and amazon_data_expires_at is not null and amazon_data_expires_at<=now() and published=true;
$job$);
