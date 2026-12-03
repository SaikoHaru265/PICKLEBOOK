<?php
session_start();

$serverName = "LAPTOP-LU9GF9V1\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PICKLEBOOK",
    "Uid" => "",
    "PWD" => "",
    "ReturnDatesAsStrings" => true
];

$connected = sqlsrv_connect($serverName, $connectionOptions);

if ($connected == false) {
    die(print_r(sqlsrv_errors(), true));
}
?>