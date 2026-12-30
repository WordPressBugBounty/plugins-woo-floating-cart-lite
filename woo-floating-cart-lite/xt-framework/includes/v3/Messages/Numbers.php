<?php
/**
 * Phone numbers and text messages.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a number says about its country and time, and how many parts a text is billed as.
 */
final class Numbers {

	/**
	 * Country calling code => countries.
	 */
	const CODES = '1:US,CA,PR,DO,JM,TT,BS,BB,AG,AI,BM,DM,GD,GU,KN,KY,LC,MP,MS,SX,TC,VC,VG,VI,AS;7:RU,KZ;20:EG;27:ZA;30:GR;31:NL;32:BE;33:FR;34:ES;36:HU;39:IT,VA;40:RO;41:CH;43:AT;44:GB,GG,JE,IM;45:DK;46:SE;47:NO,SJ;48:PL;49:DE;51:PE;52:MX;53:CU;54:AR;55:BR;56:CL;57:CO;58:VE;60:MY;61:AU,CX,CC;62:ID;63:PH;64:NZ;65:SG;66:TH;81:JP;82:KR;84:VN;86:CN;90:TR;91:IN;92:PK;93:AF;94:LK;95:MM;98:IR;211:SS;212:MA,EH;213:DZ;216:TN;218:LY;220:GM;221:SN;222:MR;223:ML;224:GN;225:CI;226:BF;227:NE;228:TG;229:BJ;230:MU;231:LR;232:SL;233:GH;234:NG;235:TD;236:CF;237:CM;238:CV;239:ST;240:GQ;241:GA;242:CG;243:CD;244:AO;245:GW;248:SC;249:SD;250:RW;251:ET;252:SO;253:DJ;254:KE;255:TZ;256:UG;257:BI;258:MZ;260:ZM;261:MG;262:RE,YT;263:ZW;264:NA;265:MW;266:LS;267:BW;268:SZ;269:KM;291:ER;297:AW;298:FO;299:GL;350:GI;351:PT;352:LU;353:IE;354:IS;355:AL;356:MT;357:CY;358:FI,AX;359:BG;370:LT;371:LV;372:EE;373:MD;374:AM;375:BY;376:AD;377:MC;378:SM;380:UA;381:RS;382:ME;383:XK;385:HR;386:SI;387:BA;389:MK;420:CZ;421:SK;423:LI;500:FK;501:BZ;502:GT;503:SV;504:HN;505:NI;506:CR;507:PA;509:HT;590:GP,BL,MF;591:BO;592:GY;593:EC;594:GF;595:PY;596:MQ;597:SR;598:UY;599:CW,BQ;670:TL;673:BN;674:NR;675:PG;676:TO;677:SB;678:VU;679:FJ;680:PW;681:WF;682:CK;685:WS;687:NC;689:PF;852:HK;853:MO;855:KH;856:LA;880:BD;886:TW;960:MV;961:LB;962:JO;963:SY;964:IQ;965:KW;966:SA;967:YE;968:OM;970:PS;971:AE;972:IL;973:BH;974:QA;975:BT;976:MN;977:NP;992:TJ;993:TM;994:AZ;995:GE;996:KG;998:UZ';

	/**
	 * Letters a text can hold in the small alphabet of text messages (GSM 03.38). Those in the second list count double.
	 */
	const SMALL  = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
	const DOUBLE = "^{}\\[~]|€\f";

	/**
	 * Calling codes, made once.
	 *
	 * @var array<string,string[]>
	 */
	private static $codes = array();

	/**
	 * Calling code => countries.
	 *
	 * @return array<string,string[]>
	 */
	public static function codes() {
		if ( ! self::$codes ) {
			foreach ( explode( ';', self::CODES ) as $one ) {
				list( $code, $countries ) = explode( ':', $one );
				self::$codes[ $code ]     = explode( ',', $countries );
			}
		}
		return self::$codes;
	}

	/**
	 * Calling code of a country.
	 *
	 * @param string $country Two letters.
	 * @return string '' when it is not known.
	 */
	public static function code_of( $country ) {
		foreach ( self::codes() as $code => $countries ) {
			if ( in_array( strtoupper( $country ), $countries, true ) ) {
				return (string) $code;
			}
		}
		return '';
	}

	/**
	 * A number as the services want it: +31612345678.
	 *
	 * @param string $raw     As somebody typed it.
	 * @param string $country Country of a number that names none, two letters.
	 * @return string '' when it cannot be a phone number.
	 */
	public static function e164( $raw, $country = '' ) {
		$raw = trim( (string) $raw );
		// "+44 (0)20 ..." : the nought in brackets is only for calls inside the country.
		$raw    = preg_replace( '/^(\+|00)([\d\s.-]*)\(0\)/', '$1$2', $raw );
		$plus   = '+' === substr( $raw, 0, 1 );
		$digits = preg_replace( '/\D/', '', $raw );
		if ( ! $plus && 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
			$plus   = true;
		}
		if ( ! $plus ) {
			$code = self::code_of( $country );
			if ( '' === $code || preg_match( '/[a-z]/i', $raw ) ) {
				return '';
			}
			if ( '1' === $code && 11 === strlen( $digits ) && '1' === $digits[0] ) {
				$digits = substr( $digits, 1 );
			}
			if ( '39' !== $code && '378' !== $code ) {
				// Italy keeps its nought.
				$digits = preg_replace( '/^0/', '', $digits );
			}
			$digits = $code . $digits;
		}
		$known = '' !== self::prefix( $digits );
		return $known && preg_match( '/^[1-9]\d{7,14}$/', $digits ) ? '+' . $digits : '';
	}

	/**
	 * Calling code at the start of a number.
	 *
	 * @param string $digits Digits without plus.
	 * @return string
	 */
	private static function prefix( $digits ) {
		foreach ( array( 1, 2, 3 ) as $n ) {
			$code = substr( $digits, 0, $n );
			if ( isset( self::codes()[ $code ] ) ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Time zones somebody with this number can be in. The zone of the event when it lies in that country, else every zone
	 * the country has.
	 *
	 * @param string $e164 Number.
	 * @param string $home Zone of the event.
	 * @return string[]
	 */
	public static function zones( $e164, $home ) {
		$code  = self::prefix( ltrim( $e164, '+' ) );
		$zones = array();
		foreach ( '' === $code ? array() : self::codes()[ $code ] as $country ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A country this PHP does not know gives a warning.
			$zones = array_merge( $zones, (array) @\DateTimeZone::listIdentifiers( \DateTimeZone::PER_COUNTRY, $country ) );
			if ( '1' === $code && 'CA' === $country ) {
				// The islands share the code; America and Canada are wide enough.
				break;
			}
		}
		$zones = array_values( array_unique( array_filter( $zones ) ) );
		return ! $zones || in_array( $home, $zones, true ) ? array( $home ) : $zones;
	}

	/**
	 * The first moment from now on at which a message may arrive.
	 *
	 * @param string[] $zones Zones, every one of them must be awake.
	 * @param int      $at    Unix time.
	 * @param int      $from  Hour the quiet starts, 0 to 23.
	 * @param int      $till  Hour it ends.
	 * @param int      $way   1 = the next moment, -1 = the last one before.
	 * @return int Unix time; `$at` itself when it is fine, or when there is no such moment within a day.
	 */
	public static function awake( array $zones, $at, $from, $till, $way = 1 ) {
		if ( (int) $from === (int) $till ) {
			return (int) $at;
		}
		$places = array();
		foreach ( $zones as $name ) {
			$places[] = self::zone( $name );
		}
		for ( $step = 0; $step <= 96; $step++ ) {
			// Whole quarters: a zone can be 30 or 45 minutes off.
			$time = $step ? ( $way > 0 ? ( intdiv( $at, 900 ) + $step ) * 900 : ( intdiv( $at, 900 ) - $step + 1 ) * 900 - 1 ) : $at;
			$fine = true;
			foreach ( $places as $zone ) {
				$hour  = (int) ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $zone )->format( 'G' );
				$quiet = $from < $till ? ( $hour >= $from && $hour < $till ) : ( $hour >= $from || $hour < $till );
				if ( $quiet ) {
					$fine = false;
					break;
				}
			}
			if ( $fine ) {
				return (int) $time;
			}
		}
		return (int) $at;
	}

	/**
	 * How a text is billed.
	 *
	 * @param string $text Text.
	 * @return array{parts:int,small:bool,length:int,strange:string[]} `small`: the alphabet with 160 letters a part; `strange`: letters that make it the big one.
	 */
	public static function parts( $text ) {
		$letters = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		$letters = $letters ? $letters : array();
		$length  = 0;
		$strange = array();
		foreach ( $letters as $letter ) {
			if ( false !== strpos( self::SMALL, $letter ) ) {
				++$length;
			} elseif ( false !== strpos( self::DOUBLE, $letter ) ) {
				$length += 2;
			} else {
				$strange[ $letter ] = $letter;
			}
		}
		if ( $strange ) {
			$length = 0;
			foreach ( $letters as $letter ) {
				// Outside the first plane a letter takes two places.
				$length += strlen( $letter ) > 3 ? 2 : 1;
			}
		}
		$one  = $strange ? 70 : 160;
		$more = $strange ? 67 : 153;
		return array(
			'parts'   => 0 === $length ? 0 : ( $length <= $one ? 1 : (int) ceil( $length / $more ) ),
			'small'   => ! $strange,
			'length'  => $length,
			'strange' => array_slice( array_values( $strange ), 0, 8 ),
		);
	}

	/**
	 * A number for a list: only its start and its end.
	 *
	 * @param string $e164 Number.
	 * @return string
	 */
	public static function hide( $e164 ) {
		return strlen( $e164 ) < 7 ? '' : substr( $e164, 0, 3 ) . ' ••• ' . substr( $e164, -3 );
	}

	/**
	 * Time zone from a name.
	 *
	 * @param string $name Name.
	 * @return \DateTimeZone The site's when the name is not known.
	 */
	private static function zone( $name ) {
		$zone = \XTFW\Repeats::zone( $name );
		return $zone ? $zone : wp_timezone();
	}
}
