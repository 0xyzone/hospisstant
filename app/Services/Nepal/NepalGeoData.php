<?php

namespace App\Services\Nepal;

final class NepalGeoData
{
    /**
     * @return array<string, string>
     */
    public static function provinces(): array
    {
        return [
            'Koshi' => 'Koshi Province',
            'Madhesh' => 'Madhesh Province',
            'Bagmati' => 'Bagmati Province',
            'Gandaki' => 'Gandaki Province',
            'Lumbini' => 'Lumbini Province',
            'Karnali' => 'Karnali Province',
            'Sudurpashchim' => 'Sudurpashchim Province',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function districtsByProvince(): array
    {
        return [
            'Koshi' => ['Bhojpur', 'Dhankuta', 'Ilam', 'Jhapa', 'Khotang', 'Morang', 'Okhaldhunga', 'Panchthar', 'Sankhuwasabha', 'Solukhumbu', 'Sunsari', 'Taplejung', 'Terhathum', 'Udayapur'],
            'Madhesh' => ['Bara', 'Dhanusha', 'Mahottari', 'Parsa', 'Rautahat', 'Saptari', 'Sarlahi', 'Siraha'],
            'Bagmati' => ['Bhaktapur', 'Chitwan', 'Dhading', 'Dolakha', 'Kathmandu', 'Kavrepalanchok', 'Lalitpur', 'Makwanpur', 'Nuwakot', 'Ramechhap', 'Rasuwa', 'Sindhuli', 'Sindhupalchok'],
            'Gandaki' => ['Baglung', 'Gorkha', 'Kaski', 'Lamjung', 'Manang', 'Mustang', 'Myagdi', 'Nawalpur', 'Parbat', 'Syangja', 'Tanahun'],
            'Lumbini' => ['Arghakhanchi', 'Banke', 'Bardiya', 'Dang', 'Eastern Rukum', 'Gulmi', 'Kapilvastu', 'Palpa', 'Parasi', 'Pyuthan', 'Rolpa', 'Rupandehi'],
            'Karnali' => ['Dailekh', 'Dolpa', 'Humla', 'Jajarkot', 'Jumla', 'Kalikot', 'Mugu', 'Salyan', 'Surkhet', 'Western Rukum'],
            'Sudurpashchim' => ['Achham', 'Baitadi', 'Bajhang', 'Bajura', 'Dadeldhura', 'Darchula', 'Doti', 'Kailali', 'Kanchanpur'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function allDistricts(): array
    {
        $districts = [];
        foreach (self::districtsByProvince() as $province => $list) {
            foreach ($list as $district) {
                $districts[$district] = "{$district} ({$province})";
            }
        }
        ksort($districts);

        return $districts;
    }
}
