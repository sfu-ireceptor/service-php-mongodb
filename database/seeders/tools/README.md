# Test seed data tools

The seed data for the cell, expression, reactivity, clone and stat tests
(`samples_covid19.json`, `cell.json`, `expression.json`, `reactivity.json`,
`clone.json` and `stat.json`, loaded by `AirrCollectionsSeeder`) is a small
subset of the covid19-1.ireceptor.org repository. These scripts rebuild it.

```bash
python3 fetch_covid19.py /tmp/covid19   # fetch API responses
python3 build_seed.py /tmp/covid19      # convert them, writing to database/seeders
```

The repertoires and the number of records taken are set at the top of
`fetch_covid19.py`. If the records on covid19-1 change, the expected values in
the feature tests have to be updated too.

## Converting API responses to repository documents

The API does not return what is stored in MongoDB. `airr_to_mongo.py` reverses
the AIRR-iReceptor mapping file (`config/AIRR-iReceptorMapping-testing.txt`):

- mapped fields are renamed from `ir_adc_api_response` to `ir_repository`, after
  flattening nested objects to their dotted response names
  (`property.label` is stored as `property`, `property.id` as `property_id`)
- fields of type `object` (`subject.genotype`) are stored whole
- comma-joined strings are split back into arrays where `ir_repository_is_array`
  is TRUE, and values are cast to `ir_repository_type`
- fields the service passes through unmapped (such as
  `ir_annotation_set_metadata_id_cell`) already carry their repository name
- null placeholders the service adds for missing AIRR fields are dropped; nulls
  in iReceptor (`IR_*`) and unmapped fields are stored values and are kept

Whether a null is a placeholder depends on the query path. The responses fetched
here come from filters on `repertoire_id` and `cell_id` and from single
repertoire lookups, which add no placeholders to iReceptor fields.

Statistics are rebuilt as one `stat` document per data entry, with the statistic
named by its `ir_repository` name (`v_subgroup_unique` is stored as
`v_family_unique`).

To check a conversion, seed the database and send the same queries to the
service. Its responses should match the fetched ones.
