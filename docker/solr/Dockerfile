FROM solr:9

# Solr 9.8+ ignores <lib> directives in solrconfig.xml, so modules are loaded
# here. Only analysis-extras is needed (ICU collation fields). extraction is
# left out on purpose: /update/extract (Tika) is unused, as search_api_attachments
# is not installed. Add it back if attachments ever get indexed.
ENV SOLR_MODULES="analysis-extras"

USER root

RUN mkdir /solr-conf
COPY .solr/core /solr-conf/conf/

COPY docker/solr/start.sh /solr-conf/
RUN chmod +x /solr-conf/start.sh

USER solr
CMD ["/solr-conf/start.sh"]
