create or replace function public.ca_queue_amazon_recipe_discovery()
returns trigger language plpgsql security definer set search_path=public,pg_temp as $$
declare is_published boolean:=false; recipe_label text; recipe_identifier text; kind text;
begin
  if tg_table_name='chrisandandres_burgers' then
    is_published:=new.status='published' and new.recipe_published;
    if tg_op='UPDATE' then
      is_published:=is_published and (old.status is distinct from new.status or old.recipe_published is distinct from new.recipe_published or old.instructions is distinct from new.instructions or old.ingredients is distinct from new.ingredients);
    end if;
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