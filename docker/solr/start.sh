#!/bin/bash
set -e

# Since Solr 9 the image keeps its helper scripts on PATH (/opt/docker-solr is gone).
precreate-core dev /solr-conf
exec solr-foreground
