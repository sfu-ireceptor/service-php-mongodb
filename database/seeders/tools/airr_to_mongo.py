"""Convert ADC API (iReceptor service) JSON responses back into the MongoDB
documents they were generated from, using the AIRR-iReceptor mapping file.

usage: python3 airr_to_mongo.py MAPPING TYPE RESPONSE.json > documents.json
  TYPE is cell, clone, expression, receptor, reactivity or repertoire

- mapped fields: ir_adc_api_response name -> ir_repository name
- nested objects are flattened to their dotted response names first
  (study.study_type.label, sample.0.sample_id)
- fields the service passed through unmapped already carry their ir_repository name
- comma-joined strings are split where ir_repository_is_array is TRUE, values are
  cast to ir_repository_type, and null placeholders for missing AIRR fields are
  dropped (nulls in IR_* and unmapped fields are stored values and are kept)
"""
import csv
import json
import sys

# same ir_class lists as the PHP models
CLASSES = {
    'cell': ['cell', 'ir_cell', 'Cell', 'IR_Cell'],
    'clone': ['clone', 'ir_clone', 'Clone', 'IR_Clone'],
    'expression': ['geneexpression', 'cellexpression', 'ir_expression', 'GeneExpression', 'CellExpression', 'IR_Expression'],
    'receptor': ['receptor', 'ir_receptor', 'Receptor', 'IR_Receptor'],
    'reactivity': ['reactivity', 'ir_reactivity', 'Reactivity', 'IR_Reactivity'],
    'repertoire': ['repertoire', 'ir_repertoire', 'Repertoire', 'IR_Repertoire'],
}
RESPONSE_KEY = {'cell': 'Cell', 'clone': 'Clone', 'expression': 'CellExpression', 'receptor': 'Receptor', 'reactivity': 'Reactivity', 'repertoire': 'Repertoire'}


def load_mapping(path, data_type):
    rows = [r for r in csv.DictReader(open(path), delimiter='\t') if r['ir_class'] in CLASSES[data_type]]
    by_response, by_repository = {}, {}
    for r in rows:
        if not r['ir_repository']:
            continue
        if r['ir_adc_api_response']:
            if r['ir_adc_api_response'] in by_response:
                sys.exit('duplicate response name ' + r['ir_adc_api_response'])
            by_response[r['ir_adc_api_response']] = r
        by_repository[r['ir_repository']] = r
    return by_response, by_repository


def cast(value, row):
    if row['ir_repository_is_array'] == 'TRUE':
        if isinstance(value, str):
            value = value.split(',') if value != '' else []
        if not isinstance(value, list):
            value = [value]
        return [cast_scalar(v, row['ir_repository_type']) for v in value]
    return cast_scalar(value, row['ir_repository_type'])


def cast_scalar(value, db_type):
    if db_type == 'integer':
        return int(value)
    if db_type == 'number':
        return value if isinstance(value, (int, float)) and not isinstance(value, bool) else float(value)
    if db_type == 'boolean':
        return value if isinstance(value, bool) else str(value).lower() in ('true', 't', '1')
    if db_type == 'object':
        return value
    if db_type == 'string':
        return value if isinstance(value, str) else json.dumps(value) if isinstance(value, (dict, list)) else str(value)
    return value


def flatten(value, objects, path=''):
    # nested objects and lists of objects -> {"study.study_type.label": x, "sample.0.sample_id": y}
    #  lists of scalars are kept whole, they are array fields, and so are fields
    #  stored as a whole object (ir_repository_type object, e.g. subject.genotype)
    if path in objects:
        return {path: value}
    if isinstance(value, dict):
        items = value.items()
    elif isinstance(value, list) and value and all(isinstance(v, dict) for v in value):
        items = enumerate(value)
    else:
        return {path: value}
    out = {}
    for k, v in items:
        out.update(flatten(v, objects, f'{path}.{k}' if path else str(k)))
    return out


def to_mongo(record, by_response, by_repository):
    doc = {}
    objects = {k for k, r in by_response.items() if r['ir_repository_type'] == 'object'}
    for key, value in flatten(record, objects).items():
        row = by_response.get(key) or by_repository.get(key)
        if row is not None:
            # the service returns AIRR fields missing from the database as null placeholders,
            #  but never iReceptor (IR_*) fields, so a null there is the stored value
            if value is not None:
                doc[row['ir_repository']] = cast(value, row)
            elif row['ir_class'].lower().startswith('ir_'):
                doc[row['ir_repository']] = None
        elif '.' not in key:
            doc[key] = value  # top-level field not in the mapping: stored as is, null included
        else:
            print('dropped unmapped nested field ' + key, file=sys.stderr)
    return doc


if __name__ == '__main__':
    mapping, data_type, response_file = sys.argv[1:4]
    by_response, by_repository = load_mapping(mapping, data_type)
    response = json.load(open(response_file))
    docs = [to_mongo(r, by_response, by_repository) for r in response[RESPONSE_KEY[data_type]]]
    json.dump(docs, sys.stdout, indent=4)
    print()
