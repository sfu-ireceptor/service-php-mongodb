"""Build the test seed documents from the responses saved by fetch_covid19.py

usage: python3 build_seed.py RESPONSE_DIR [OUT_DIR]

OUT_DIR defaults to database/seeders. Writes samples_covid19.json, cell.json,
expression.json, reactivity.json, clone.json and stat.json.
"""
import csv
import glob
import json
import os
import sys

import airr_to_mongo
from fetch_covid19 import CELL_REPERTOIRES, CLONE_REPERTOIRE, STATS_REPERTOIRES

TOOLS = os.path.dirname(os.path.abspath(__file__))
MAPPING = os.path.join(TOOLS, '..', '..', '..', 'config', 'AIRR-iReceptorMapping-testing.txt')


def convert(data_type, files):
    by_response, by_repository = airr_to_mongo.load_mapping(MAPPING, data_type)
    docs = []
    for f in files:
        response = json.load(open(f))
        docs += [airr_to_mongo.to_mongo(r, by_response, by_repository) for r in response[airr_to_mongo.RESPONSE_KEY[data_type]]]
    return docs


def stat_docs(files):
    # each entry of a statistic's data list is one document in the stat collection, named
    #  by the statistic's ir_repository name (e.g. v_subgroup_unique is stored as v_family_unique)
    stat_names = {r['irplus_stats_api_response']: r['ir_repository'] for r in csv.DictReader(open(MAPPING), delimiter='\t')
                  if r['ir_class'] == 'IRPlus_stats' and r['irplus_stats_api_response'] and r['ir_repository']}
    docs = []
    for f in files:
        for result in json.load(open(f))['Result']:
            connector = result['repertoire']['repertoire_id']
            for statistic in result['statistics']:
                for d in statistic['data']:
                    docs.append({'ir_annotation_set_metadata_id': connector, 'name': stat_names[statistic['statistic_name']],
                                 'value': d['key'], 'count': d['count']})
    return docs


def write(name, docs):
    with open(os.path.join(OUT, name + '.json'), 'w') as fh:
        json.dump(docs, fh, indent=4, ensure_ascii=False)
        fh.write('\n')
    print(name, len(docs))


if __name__ == '__main__':
    IN = sys.argv[1]
    OUT = sys.argv[2] if len(sys.argv) > 2 else os.path.join(TOOLS, '..')

    def path(name):
        return os.path.join(IN, name + '.json')

    repertoires = CELL_REPERTOIRES + STATS_REPERTOIRES + [CLONE_REPERTOIRE]
    write('samples_covid19', convert('repertoire', [path('repertoire-' + r) for r in repertoires]))
    write('cell', convert('cell', [path('cell-' + r) for r in CELL_REPERTOIRES]))
    write('expression', convert('expression', sorted(glob.glob(path('expression-*')))))
    write('reactivity', convert('reactivity', [path('reactivity-' + r) for r in CELL_REPERTOIRES]))
    write('clone', convert('clone', [path('clone-' + CLONE_REPERTOIRE)]))
    write('stat', stat_docs([path(f'stats-{e}-{r}') for r in STATS_REPERTOIRES for e in ('count', 'junction_length', 'gene_usage')]))
