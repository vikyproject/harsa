FROM mysql:8.0
COPY harsa.cnf /etc/mysql/conf.d/harsa.cnf
RUN sed -i 's/\r$//' /etc/mysql/conf.d/harsa.cnf
EXPOSE 3306