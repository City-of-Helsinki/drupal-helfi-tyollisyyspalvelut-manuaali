FROM solr:9

# Solr 9.8+ ignores <lib> directives in solrconfig.xml; load the modules
# Search API Solr needs (ICU collation fields need analysis-extras).
ENV SOLR_MODULES="extraction,langid,ltr,analysis-extras"

USER root

RUN mkdir /solr-conf
COPY .solr/core /solr-conf/conf/

COPY docker/solr/start.sh /solr-conf/
RUN chmod +x /solr-conf/start.sh

USER solr
CMD ["/solr-conf/start.sh"]
