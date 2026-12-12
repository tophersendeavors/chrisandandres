do $schedule$
declare job_id bigint;
begin
  for job_id in select jobid from cron.job where jobname='chrisandandres-amazon-expiry-cleanup' loop
    perform cron.unschedule(job_id);
  end loop;
  perform cron.schedule('chrisandandres-amazon-expiry-cleanup','*/10 * * * *',
    'select public.ca_cleanup_expired_amazon_products();');
end
$schedule$;