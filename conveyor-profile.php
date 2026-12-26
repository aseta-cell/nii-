<?php
// Normal ranges of the ECO-FLOW conveyor for the AI diagnostics on mashstroy.html.
// Change the numbers here when the real machine data are known (motor nameplate,
// pilot tests), then git push and git pull on the server.
//
// "provisional" => true shows a note on the panel that the ranges are preliminary.
return [
    "machine"     => "MS-CNV-0001",
    "controller"  => "ПЛК",              // shown in diagnostics: "Нет связи с контроллером (ПЛК)"
    "provisional" => true,               // set false after checking with the motor nameplate

    // Motor: DC treadmill motor. TODO: replace with the nameplate values.
    "voltage_min" => 150, "voltage_max" => 190,   // V
    "current_typ" => 8.0, "current_max" => 12.0,  // A
    "motor_t_max" => 80,                          // °C

    // Belt
    "speed_min" => 0.2, "speed_max" => 2.0,       // m/s
    "load_max"  => 300,                           // kg on the belt
    "offset_max" => 20,                           // mm, belt drift to the side

    // Bearings: 1–2 drive drum, 3–4 tail drum
    "bearing_t_max" => 70,                        // °C
    "vib_typ" => 1.8, "vib_max" => 4.5,           // mm/s RMS (ISO 10816, small machines: 4.5 = alarm zone)

    // Air cushion
    "air_typ" => 5.2, "air_min" => 4.5, "air_max" => 6.0, // kPa
];
