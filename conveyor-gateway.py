#!/usr/bin/env python3
"""
ECO-FLOW conveyor gateway: PLC (Modbus TCP) -> nii-arai-publishhouse.kz/conveyor-api.php

Runs on a small industrial PC or Raspberry Pi in the electrical cabinet, next to the PLC.
Every 2 seconds it reads the PLC registers and sends one snapshot to the website,
where the AI diagnostics and the online panel on mashstroy.html use it.
The gateway only READS the PLC: it never writes commands to the machine.

Setup:
    pip install pymodbus==3.6.9 requests
    export CONVEYOR_TOKEN=...        # the same value as "conveyor_token" in config.local.php
    python3 conveyor-gateway.py

The register addresses below are an example. Set them to the addresses that the
PLC program (OWEN / Siemens / Delta ...) uses, together with the PLC programmer.
"""
import os
import sys
import time

import requests
from pymodbus.client import ModbusTcpClient

PLC_HOST = os.environ.get("PLC_HOST", "192.168.1.10")
PLC_PORT = int(os.environ.get("PLC_PORT", "502"))
PLC_UNIT = int(os.environ.get("PLC_UNIT", "1"))
API_URL = os.environ.get("CONVEYOR_API", "https://nii-arai-publishhouse.kz/conveyor-api.php")
TOKEN = os.environ.get("CONVEYOR_TOKEN", "")
MACHINE = os.environ.get("CONVEYOR_MACHINE", "MS-CNV-0001")
PERIOD_S = 2.0

# key on the website: (holding register address, scale). value = register / scale.
# Signed 16-bit registers are supported (beltOffset can be negative).
REGISTERS = {
    "beltSpeed":           (0, 100),   # m/s * 100
    "motorRPM":            (1, 1),     # rpm
    "current":             (2, 10),    # A * 10
    "voltage":             (3, 1),     # V
    "load":                (4, 1),     # kg
    "airPressure":         (5, 100),   # kPa * 100, start of the air chamber
    "airPressure2":        (6, 100),   # kPa * 100, end of the air chamber
    "motorTemperature":    (7, 10),    # °C * 10
    "bearing1Temperature": (8, 10),    # °C * 10, drive drum
    "bearing2Temperature": (9, 10),
    "bearing3Temperature": (10, 10),   # tail drum
    "bearing4Temperature": (11, 10),
    "vibration":           (12, 100),  # mm/s * 100, drive drum
    "vibration2":          (13, 100),  # mm/s * 100, tail drum
    "beltOffset":          (14, 1),    # mm, + = right
    "throughput":          (15, 1),    # kg/h
}
REG_STATE = 20        # 0 STOPPED, 1 RUNNING, 2 PAUSED, 3 WARNING, 4 FAULT, 5 EMERGENCY
REG_SETPOINT = 21     # speed setpoint, m/s * 100
REG_CYCLES = 22
REG_TRIP = 23         # trip code, see TRIPS
REG_AIR_ON = 24       # 1 = air cushion blower on
STATES = {0: "STOPPED", 1: "RUNNING", 2: "PAUSED", 3: "WARNING", 4: "FAULT", 5: "EMERGENCY"}
TRIPS = {0: None, 1: "Перегрузка по току", 2: "Перегрев двигателя", 3: "Высокая вибрация",
         4: "Заклинивание ленты", 5: "Сход ленты", 6: "Нажата аварийная кнопка", 7: "Аварийный трос"}

N_REGS = 25


def signed(v):
    return v - 65536 if v >= 32768 else v


def read_snapshot(client, started):
    rr = client.read_holding_registers(0, N_REGS, slave=PLC_UNIT)
    if rr.isError():
        raise IOError(f"Modbus error: {rr}")
    r = rr.registers
    snap = {key: round(signed(r[addr]) / scale, 3) for key, (addr, scale) in REGISTERS.items()}
    if "current" in snap and "voltage" in snap:
        snap["power"] = round(snap["current"] * snap["voltage"], 1)
    snap["airCushion"] = 1 if r[REG_AIR_ON] else 0
    return {
        "machine": MACHINE,
        "state": STATES.get(r[REG_STATE], "WARNING"),
        "trip_reason": TRIPS.get(r[REG_TRIP], f"Код аварии {r[REG_TRIP]}"),
        "speed_setpoint": r[REG_SETPOINT] / 100,
        "cycles": r[REG_CYCLES],
        "uptime_s": int(time.time() - started),
        "snapshot": snap,
    }


def main():
    if not TOKEN:
        sys.exit("Set CONVEYOR_TOKEN (the same as conveyor_token in config.local.php).")
    client = ModbusTcpClient(PLC_HOST, port=PLC_PORT, timeout=3)
    started = time.time()
    while True:
        t0 = time.time()
        try:
            if not client.connected:
                client.connect()
            data = read_snapshot(client, started)
            res = requests.post(API_URL, json=data, headers={"X-Device-Token": TOKEN}, timeout=5)
            print(time.strftime("%H:%M:%S"), data["state"], res.status_code, flush=True)
        except Exception as e:  # keep running: network or PLC can drop for a moment
            print(time.strftime("%H:%M:%S"), "error:", e, flush=True)
            client.close()
        time.sleep(max(0.0, PERIOD_S - (time.time() - t0)))


if __name__ == "__main__":
    main()
