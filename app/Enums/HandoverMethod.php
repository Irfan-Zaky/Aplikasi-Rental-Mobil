<?php

namespace App\Enums;

/**
 * Cara mobil diserahkan: diantar ke alamat customer atau diambil di garasi.
 */
enum HandoverMethod: string
{
    case Diantar = 'Diantar';
    case AmbilDiGarasi = 'Ambil di garasi';
}
