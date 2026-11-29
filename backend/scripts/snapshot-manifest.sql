SET search_path TO public;
SET timezone TO 'UTC';
SET extra_float_digits TO 3;

-- Every user table, including unknown tables and EF migration history, is retained.
SELECT format('SELECT json_build_array(''rows'', %L, count(*))::text FROM %I.%I;', n.nspname || '.' || c.relname, n.nspname, c.relname)
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE c.relkind IN ('r','p') AND n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname !~ '^pg_toast'
ORDER BY n.nspname, c.relname
\gexec

SELECT format('SELECT json_build_array(''pk'', %L, %s)::text FROM %I.%I ORDER BY %s;', n.nspname || '.' || c.relname, string_agg(format('%I', a.attname), ', ' ORDER BY k.ordinality), n.nspname, c.relname, string_agg(format('%I', a.attname), ', ' ORDER BY k.ordinality))
FROM pg_index i JOIN pg_class c ON c.oid=i.indrelid JOIN pg_namespace n ON n.oid=c.relnamespace
CROSS JOIN LATERAL unnest(i.indkey) WITH ORDINALITY k(attnum, ordinality)
JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum=k.attnum
WHERE i.indisprimary AND n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname !~ '^pg_toast'
GROUP BY n.nspname,c.relname ORDER BY n.nspname,c.relname
\gexec

SELECT format('SELECT json_build_array(''money'', %L, %L, coalesce(sum(%I),0)::text)::text FROM %I.%I;', table_schema || '.' || table_name, column_name, column_name, table_schema, table_name)
FROM information_schema.columns WHERE data_type='numeric' AND table_schema NOT IN ('pg_catalog','information_schema')
ORDER BY table_schema, table_name, ordinal_position
\gexec

SELECT json_build_array('column', n.nspname, c.relname, a.attnum, a.attname, format_type(a.atttypid,a.atttypmod), a.attnotnull, a.attidentity, a.attgenerated, pg_get_expr(d.adbin,d.adrelid))::text
FROM pg_attribute a JOIN pg_class c ON c.oid=a.attrelid JOIN pg_namespace n ON n.oid=c.relnamespace LEFT JOIN pg_attrdef d ON d.adrelid=a.attrelid AND d.adnum=a.attnum
WHERE c.relkind IN ('r','p','v','m','f') AND a.attnum>0 AND NOT a.attisdropped AND n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname !~ '^pg_toast'
ORDER BY n.nspname,c.relname,a.attnum;

SELECT json_build_array('constraint', n.nspname,c.relname,co.conname,pg_get_constraintdef(co.oid))::text
FROM pg_constraint co JOIN pg_class c ON c.oid=co.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace
WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname !~ '^pg_toast' ORDER BY n.nspname,c.relname,co.conname;

SELECT json_build_array('index', schemaname,tablename,indexname,indexdef)::text FROM pg_indexes
WHERE schemaname NOT IN ('pg_catalog','information_schema') AND schemaname !~ '^pg_toast' ORDER BY schemaname,tablename,indexname;

SELECT json_build_array('sequence',schemaname,sequencename,data_type::text,start_value,min_value,max_value,increment_by,cycle,cache_size)::text FROM pg_sequences
WHERE schemaname NOT IN ('pg_catalog','information_schema') ORDER BY schemaname,sequencename;

SELECT json_build_array('view',schemaname,viewname,definition)::text FROM pg_views
WHERE schemaname NOT IN ('pg_catalog','information_schema') ORDER BY schemaname,viewname;
