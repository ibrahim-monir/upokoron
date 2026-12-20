<?php
namespace App\Support;
class BangladeshAreas {
 public static function districts(): array { return ['Bagerhat','Bandarban','Barguna','Barishal','Bhola','Bogura','Brahmanbaria','Chandpur','Chattogram','Chuadanga','Cox\'s Bazar','Cumilla','Dhaka','Dinajpur','Faridpur','Feni','Gaibandha','Gazipur','Gopalganj','Habiganj','Jamalpur','Jashore','Jhalokati','Jhenaidah','Joypurhat','Khagrachhari','Khulna','Kishoreganj','Kurigram','Kushtia','Lakshmipur','Lalmonirhat','Madaripur','Magura','Manikganj','Meherpur','Moulvibazar','Munshiganj','Mymensingh','Naogaon','Narail','Narayanganj','Narsingdi','Natore','Netrokona','Nilphamari','Noakhali','Pabna','Panchagarh','Patuakhali','Pirojpur','Rajbari','Rajshahi','Rangamati','Rangpur','Satkhira','Shariatpur','Sherpur','Sirajganj','Sunamganj','Sylhet','Tangail','Thakurgaon','Chapainawabganj']; }
 public static function thanas(): array { return [
  'Dhaka'=>['Savar','Keraniganj','Dohar','Nawabganj','Dhamrai','Mirpur','Uttara','Motijheel','Dhanmondi','Gulshan','Banani','Mohammadpur','Jatrabari','Demra','Khilgaon','Badda','Pallabi','Kafrul','Tejgaon','Ramna','Lalbagh','Kotwali','Wari','Shyampur','Hazaribagh','Kamrangirchar','Cantonment','Airport','Turag','Uttarkhan','Dakshinkhan','Sabujbagh','Mugda','Rampura','Hatirjheel','Shahbagh','New Market','Kalabagan','Adabor','Sher-e-Bangla Nagar','Darus Salam','Rupnagar','Shah Ali','Mirpur Model','Bhashantek','Paltan','Sutrapur','Gendaria','Bangshal','Chawkbazar','Kadamtoli','Kadamtali','Shyampur','Dania','Matuail'],
  'Gazipur'=>['Gazipur Sadar','Tongi','Kaliakair','Kapasia','Kaliganj','Sreepur','Joydebpur','Bason','Konabari','Kashimpur','Pubail','Gacha'],
  'Narayanganj'=>['Narayanganj Sadar','Rupganj','Sonargaon','Araihazar','Bandar','Fatullah','Siddhirganj'],
  'Narsingdi'=>['Narsingdi Sadar','Palash','Shibpur','Raipura','Monohardi','Belabo','Madhabdi'],
  'Tangail'=>['Tangail Sadar','Mirzapur','Sakhipur','Ghatail','Kalihati','Madhupur','Gopalpur','Basail','Bhuapur','Delduar','Nagarpur','Dhanbari'],
  'Cumilla'=>['Cumilla Sadar','Daudkandi','Homna','Muradnagar','Debidwar','Barura','Chandina','Laksam','Nangalkot','Chauddagram','Burichang','Brahmanpara','Titas','Meghna','Monohorgonj','Sadar Dakshin','Adarsha Sadar'],
  'Chattogram'=>['Chattogram Sadar','Patiya','Hathazari','Raozan','Rangunia','Fatikchhari','Sitakunda','Mirsharai','Boalkhali','Anwara','Banshkhali','Chandanaish','Satkania','Lohagara','Sandwip','Karnaphuli','Pahartali','Khulshi','Double Mooring','Kotwali','Bakalia','Chandgaon','Bayazid','Halishahar','Bandar','Patenga','Agrabad'],
  'Khulna'=>['Khulna Sadar','Dumuria','Phultala','Dighalia','Terokhada','Rupsha','Batiaghata','Dacope','Paikgachha','Koyra','Sonadanga','Khalishpur','Daulatpur','Khan Jahan Ali'],
  'Rajshahi'=>['Rajshahi Sadar','Paba','Godagari','Tanore','Mohanpur','Bagmara','Durgapur','Puthia','Charghat','Bagha','Boalia','Motihar','Rajpara','Shah Makhdum'],
  'Sylhet'=>['Sylhet Sadar','Beanibazar','Golapganj','Fenchuganj','Balaganj','Osmani Nagar','Bishwanath','Companiganj','Gowainghat','Jaintiapur','Kanaighat','Zakiganj','Dakshin Surma','Kotwali','Jalalabad','Airport','Moglabazar','Shah Paran'],
  'Barishal'=>['Barishal Sadar','Bakerganj','Babuganj','Wazirpur','Banaripara','Gournadi','Agailjhara','Muladi','Hizla','Mehendiganj','Kotwali','Airport','Kaunia'],
  'Rangpur'=>['Rangpur Sadar','Gangachhara','Taraganj','Badarganj','Mithapukur','Pirganj','Kaunia','Pirgachha','Kotwali','Tajhat','Mahiganj','Haragachh'],
  'Mymensingh'=>['Mymensingh Sadar','Trishal','Bhaluka','Gaffargaon','Nandail','Ishwarganj','Muktagachha','Phulpur','Haluaghat','Dhobaura','Gouripur','Fulbaria','Tarakanda'],
 ]; }
 public static function thanasFor(?string $district): array { $all=self::thanas(); if($district && isset($all[$district])) return $all[$district]; return $district? [$district.' Sadar'] : []; }
}
