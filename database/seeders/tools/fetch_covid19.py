"""Fetch the covid19-1.ireceptor.org records used as test seed data

usage: python3 fetch_covid19.py OUT_DIR

Saves the ADC API and iReceptor Plus stats API responses as JSON files in
OUT_DIR, for build_seed.py to convert into seed documents.
"""
import json
import os
import sys
import urllib.request

HOST = 'https://covid19-1.ireceptor.org'

# single-cell repertoires (study PRJNA744851, subjects R16 and R28) with 2 cells each
CELL_REPERTOIRES = ['64d2a21b8ab142c7479d0f13', '64d2a2268ab142c7479d0f2a']
# repertoires with 2 rearrangements each and their statistics (PRJNA744851, subject R16)
STATS_REPERTOIRES = ['64bad40f836b6492baa1b746', '64bad40f836b6492baa1b747']
# clone repertoire (study PRJCA002413)
CLONE_REPERTOIRE = 'PRJCA002413-LRS1-IG-CLONE'
# expression records taken per cell, and clones taken from the clone repertoire
EXPRESSION_PER_CELL = 3
CLONES = 3


def request(path, body=None):
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(HOST + path, data=data, headers={'Content-Type': 'application/json'})
    with urllib.request.urlopen(req, timeout=300) as response:
        return json.load(response)


def save(name, response):
    with open(os.path.join(OUT, name + '.json'), 'w') as fh:
        json.dump(response, fh, indent=1, ensure_ascii=False)
    print(name)


def equals(field, value):
    return {'filters': {'op': '=', 'content': {'field': field, 'value': value}}}


if __name__ == '__main__':
    OUT = sys.argv[1]
    os.makedirs(OUT, exist_ok=True)

    for r in CELL_REPERTOIRES + STATS_REPERTOIRES + [CLONE_REPERTOIRE]:
        save('repertoire-' + r, request('/airr/v1/repertoire/' + r))

    for r in CELL_REPERTOIRES:
        cells = request('/airr/v1/cell', equals('repertoire_id', r))
        save('cell-' + r, cells)
        save('reactivity-' + r, request('/airr/v1/reactivity', equals('repertoire_id', r)))
        for cell in cells['Cell']:
            save('expression-' + cell['cell_id'], request('/airr/v1/expression', {**equals('cell_id', cell['cell_id']), 'size': EXPRESSION_PER_CELL}))

    save('clone-' + CLONE_REPERTOIRE, request('/airr/v1/clone', {**equals('repertoire_id', CLONE_REPERTOIRE), 'size': CLONES}))

    for r in STATS_REPERTOIRES:
        for entry_point in ('count', 'junction_length', 'gene_usage'):
            save(f'stats-{entry_point}-{r}', request('/irplus/v1/stats/rearrangement/' + entry_point, {'repertoires': [{'repertoire': {'repertoire_id': r}}]}))
