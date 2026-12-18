#!/bin/bash
set -e

CORE=dev
CORE_DIR="/var/solr/data/${CORE}"

# /var/solr/data is a persistent volume on OpenShift, so the core folder can
# already exist without config (e.g. only data/), and precreate-core would
# skip it. Install the config shipped in this image on every start and make
# sure core.properties exists, so Solr always loads the core. Index data in
# data/ is kept; reindex after config changes.
mkdir -p "${CORE_DIR}"
rm -rf "${CORE_DIR}/conf"
cp -r /solr-conf/conf "${CORE_DIR}/conf"
if [ ! -f "${CORE_DIR}/core.properties" ]; then
  echo "name=${CORE}" > "${CORE_DIR}/core.properties"
fi

exec solr-foreground
