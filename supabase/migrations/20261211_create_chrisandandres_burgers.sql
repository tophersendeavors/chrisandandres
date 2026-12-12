create or replace function public.ca_burger_recipe_is_complete(p_ingredients jsonb,p_instructions jsonb)
returns boolean language plpgsql immutable set search_path=pg_catalog
as $$
declare ingredient jsonb; instruction jsonb;
begin
  if jsonb_typeof(p_ingredients)<>'array' or jsonb_array_length(p_ingredients)=0
     or jsonb_typeof(p_instructions)<>'array' or jsonb_array_length(p_instructions)=0 then return false; end if;
  for ingredient in select value from jsonb_array_elements(p_ingredients) loop
    if jsonb_typeof(ingredient)<>'object' or coalesce(ingredient->>'name','')=''
       or coalesce(ingredient->>'quantity','')='' or coalesce(ingredient->>'unit','')='' then return false; end if;
  end loop;
  for instruction in select value from jsonb_array_elements(p_instructions) loop
    if jsonb_typeof(instruction)<>'string' or btrim(instruction#>>'{}')='' then return false; end if;
  end loop;
  return true;
end;
$$;
revoke all on function public.ca_burger_recipe_is_complete(jsonb,jsonb) from public;
grant execute on function public.ca_burger_recipe_is_complete(jsonb,jsonb) to authenticated;
create table if not exists public.chrisandandres_burgers (
  id uuid primary key default gen_random_uuid(),
  burger_name text not null,
  week_start date not null,
  artwork_url text,
  standalone_photo_url text,
  description text not null default '',
  ingredients jsonb not null default '[]'::jsonb,
  instructions jsonb not null default '[]'::jsonb,
  sauce_recipe jsonb not null default '{}'::jsonb,
  related_products jsonb not null default '[]'::jsonb,
  status text not null default 'draft' check (status in ('draft','published','archived')),
  recipe_published boolean not null default false,
  is_featured boolean not null default false,
  published_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now(),
  constraint ca_burger_recipe_complete check (not recipe_published or public.ca_burger_recipe_is_complete(ingredients,instructions)),
  constraint ca_burger_feature_published check (not is_featured or status='published')
);
create unique index if not exists ca_one_featured_published_burger
  on public.chrisandandres_burgers(is_featured) where is_featured and status='published';
create index if not exists ca_burgers_public_archive
  on public.chrisandandres_burgers(week_start desc) where status in ('published','archived');
alter table public.chrisandandres_burgers enable row level security;
drop policy if exists ca_burger_public_read on public.chrisandandres_burgers;
create policy ca_burger_public_read on public.chrisandandres_burgers
  for select to anon,authenticated using (status in ('published','archived'));
drop policy if exists ca_burger_owner_all on public.chrisandandres_burgers;
create policy ca_burger_owner_all on public.chrisandandres_burgers
  for all to authenticated
  using (auth.jwt()->>'email'='chris@chrisandandres.com')
  with check (auth.jwt()->>'email'='chris@chrisandandres.com');
grant select on public.chrisandandres_burgers to anon,authenticated;
grant insert,update,delete on public.chrisandandres_burgers to authenticated;
drop policy if exists ca_burger_art_public_read on storage.objects;
create policy ca_burger_art_public_read on storage.objects for select to anon,authenticated
  using (bucket_id='dp-public-assets' and name like 'chris-and-andres/burgers/%');
drop policy if exists ca_burger_art_owner_insert on storage.objects;
create policy ca_burger_art_owner_insert on storage.objects for insert to authenticated
  with check (bucket_id='dp-public-assets' and name like 'chris-and-andres/burgers/%' and auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_burger_art_owner_update on storage.objects;
create policy ca_burger_art_owner_update on storage.objects for update to authenticated
  using (bucket_id='dp-public-assets' and name like 'chris-and-andres/burgers/%' and auth.jwt()->>'email'='chris@chrisandandres.com')
  with check (bucket_id='dp-public-assets' and name like 'chris-and-andres/burgers/%' and auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_burger_art_owner_delete on storage.objects;
create policy ca_burger_art_owner_delete on storage.objects for delete to authenticated
  using (bucket_id='dp-public-assets' and name like 'chris-and-andres/burgers/%' and auth.jwt()->>'email'='chris@chrisandandres.com');
insert into public.chrisandandres_burgers
  (burger_name,week_start,artwork_url,description,status,recipe_published,is_featured,published_at)
values
  ('The Pacific Gold Double','2026-12-07','https://chrisandandres.com/assets/images/pacific-gold-double.webp',
   'Two perfectly seared plant-based smash patties layered with melted plant-based cheddar and creamy Chao cheese, caramelized sweet onions, fresh avocado, vine-ripened tomatoes, crisp lettuce, tangy dill pickles and our signature Pacific Gold sauce on a golden toasted bun.',
   'published',false,true,now())
on conflict do nothing;
