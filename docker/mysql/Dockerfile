FROM mysql:latest

RUN mkdir -p /var/log/mysql && chown mysql:mysql /var/log/mysql

COPY my.cnf /etc/mysql/conf.d/custom.cnf
