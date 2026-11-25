<?php
/**
 * Bundled PSX benchmark & Shariah constituent reference map.
 *
 * Used to enrich Shariah, KSE-100, and KMI-30 badges when running on cloud-host
 * fallback providers (e.g. TradingView). Automatically superseded whenever live
 * PSX DPS or OpenKhazana data is fetched.
 *
 * @package StockPricesForPSX
 */

declare(strict_types=1);

namespace StockPricesForPSX\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PsxIndexMembership {
	/** @var array<int, string> */
	public const KSE100 = array(
		'ABL', 'ABOT', 'AGP', 'AHCL', 'AICL', 'AIRLINK', 'AKBL', 'APL', 'ATLH', 'ATRL',
		'BAFL', 'BAHL', 'BML', 'BNWM', 'BOP', 'BWCL', 'CHCCXD', 'CNERGY', 'COLG', 'CPHL',
		'DCR', 'DGKC', 'EFERT', 'ENGROH', 'FABL', 'FATIMA', 'FCCL', 'FFC', 'FFL', 'FHAM',
		'GADT', 'GAL', 'GHGL', 'GHNI', 'GLAXO', 'HALEON', 'HBL', 'HCAR', 'HGFA', 'HINOON',
		'HMB', 'HUBC', 'IBFL', 'ILP', 'IMAGEXD', 'INDU', 'INIL', 'ISL', 'JDWS', 'JVDC',
		'KAPCO', 'KEL', 'KOHC', 'KTML', 'LCI', 'LOTCHEM', 'LUCK', 'MARI', 'MCB', 'MEBL',
		'MLCF', 'MTL', 'MUREB', 'NATF', 'NBP', 'NCPL', 'NESTLE', 'NML', 'NPL', 'OGDC',
		'PAEL', 'PAKT', 'PGLC', 'PIBTL', 'PIOC', 'PKGS', 'POL', 'POWER', 'PPLXD', 'PSEL',
		'PSO', 'PSX', 'PTC', 'SAZEW', 'SCBPL', 'SEARL', 'SHFA', 'SNGPXD', 'SRVI', 'SSGC',
		'SSOM', 'SYS', 'TGL', 'THALL', 'THCCLXD', 'TPLRF1', 'TRG', 'UBL', 'UPFL', 'YOUW',
	);

	/** @var array<int, string> */
	public const KMI30 = array(
		'AIRLINK', 'ATRL', 'CPHL', 'DGKC', 'EFERT', 'ENGROH', 'FCCL', 'FFC', 'FFL', 'GAL',
		'GHNI', 'HCAR', 'HUBC', 'LUCK', 'MARI', 'MEBL', 'MLCF', 'NML', 'NRL', 'OGDC',
		'PAEL', 'PPLXD', 'PRL', 'PSO', 'SAZEW', 'SEARL', 'SNGPXD', 'SSGC', 'SYS', 'TREET',
	);

	/** @var array<int, string> */
	public const SHARIAH = array(
		'ABOT', 'ACPL', 'ADAMS', 'AGILXD', 'AGP', 'AGTL', 'AHTM', 'AIRLINK', 'AKGL', 'ALNRS',
		'ANL', 'ANTM', 'ARCTM', 'ARPL', 'ASCNC', 'ASHT', 'ASL', 'ASTM', 'ATBA', 'ATRL',
		'AVN', 'BAFS', 'BATA', 'BBFL', 'BCL', 'BECO', 'BERG', 'BFAGRO', 'BFBIO', 'BFMOD',
		'BHAT', 'BIFO', 'BIPLXD', 'BLUEX', 'BNL', 'BNWM', 'BPLXD', 'BRRG', 'BTL', 'BUXL',
		'BWHL', 'CCM', 'CEPB', 'CFL', 'CHAS', 'CHCCXD', 'CLOV', 'CNERGY', 'COLG', 'CPHL',
		'CPPL', 'CRTM', 'CSAP', 'CWHC', 'DAAG', 'DADX', 'DCL', 'DCR', 'DFSMNC', 'DGKC',
		'DINT', 'DMC', 'DNCC', 'DOL', 'DSLNC', 'DWSMNC', 'DYNO', 'ECOP', 'EFERT', 'ELCM',
		'ELSM', 'EMCO', 'ENGROH', 'EPCL', 'EPQL', 'EXIDE', 'FABL', 'FANM', 'FASM', 'FATIMA',
		'FCCL', 'FCEPL', 'FCL', 'FECM', 'FECTC', 'FEM', 'FEROZ', 'FFC', 'FFL', 'FFLMNC',
		'FHAM', 'FIBLM', 'FILNC', 'FLYNG', 'FML', 'FPJM', 'FPRM', 'FRCL', 'FRSM', 'FTMM',
		'FTSM', 'FZCM', 'GADT', 'GAL', 'GATI', 'GATM', 'GCIL', 'GCWL', 'GDL', 'GEMBCEM',
		'GEMMEL', 'GEMPAPL', 'GFIL', 'GGGL', 'GGL', 'GHGL', 'GHNI', 'GLAXO', 'GOC', 'GTYR',
		'GVGL', 'GWLC', 'HAEL', 'HAFL', 'HALEON', 'HCAR', 'HINO', 'HINOON', 'HPL', 'HRPL',
		'HTL', 'HUBC', 'IBFL', 'IBLHL', 'ICCI', 'ICL', 'IDEAL', 'IDRT', 'ILP', 'IMAGEXD',
		'INIL', 'INKL', 'IPAK', 'IREIT', 'ISIL', 'ISL', 'ITANZ', 'ITTEFAQ', 'JATM', 'JDMT',
		'JDWS', 'JSML', 'JUBSNC', 'JVDC', 'KCL', 'KEL', 'KHYT', 'KOHC', 'KOHE', 'KOHTM',
		'KPUS', 'KSBP', 'KSTMNC', 'KTML', 'LCI', 'LEUL', 'LIVEN', 'LOADS', 'LOTCHEM', 'LPGL',
		'LUCK', 'MACFL', 'MACTER', 'MARI', 'MEBL', 'MEHT', 'MERIT', 'MFFL', 'MFL', 'MIRKS',
		'MLCF', 'MQTM', 'MRNS', 'MSCL', 'MTL', 'MUGHAL', 'MWMP', 'NATM', 'NCMLNC', 'NESTLE',
		'NETSOL', 'NML', 'NNAR', 'NONS', 'NRL', 'NRSL', 'NSRM', 'OCTOPUS', 'OGDC', 'OLPM',
		'OML', 'ORM', 'OTSU', 'PAEL', 'PAKD', 'PAKOXY', 'PAKQATAR', 'PIBTL', 'PICT', 'PIM',
		'PIOC', 'PKGS', 'PMRS', 'POML', 'POWER', 'PPLXD', 'PPP', 'PQGTL', 'PREMA', 'PRL',
		'PSEL', 'PSO', 'PSYL', 'PTL', 'QTECH', 'QUETNC', 'QUICE', 'REDCO', 'REWM', 'RMPL',
		'RPL', 'RUBYNC', 'RUPL', 'SANSM', 'SAPT', 'SARC', 'SASML', 'SAZEW', 'SEARL', 'SEL',
		'SELECT', 'SERT', 'SGF', 'SHCM', 'SHDT', 'SHFA', 'SHSML', 'SIEM', 'SINDM', 'SITC',
		'SKRSNC', 'SLGL', 'SLM', 'SMCPL', 'SMLNC', 'SNAI', 'SNGPXD', 'SOYASUP', 'SPEL', 'SPLNC',
		'SPSL', 'SRR', 'SRVI', 'SSGC', 'SSMLNC', 'SSOM', 'STCL', 'STJT', 'STL', 'STML',
		'STYLERS', 'SUHJNC', 'SURC', 'SYM', 'SYS', 'SZTM', 'TATM', 'TCORP', 'TELE', 'TGL',
		'THCCLXD', 'TICL', 'TISL', 'TOMCL', 'TOWL', 'TPLRF1', 'TREET', 'TRSM', 'UBDL', 'UDLI',
		'UDPL', 'UNITY', 'UPFL', 'WAFIXD', 'WAHDAT', 'WAHN', 'WASL', 'WAVES', 'ZAHID', 'ZALXR',
		'ZIL', 'ZTL',
	);

	/** @var array<string, array<string, bool>>|null */
	private static ?array $lookup = null;

	/**
	 * Return benchmark & Shariah flags for a normalized uppercase PSX symbol.
	 *
	 * @param string $symbol Uppercase PSX ticker.
	 * @return array{is_kse100: bool, is_kmi30: bool, is_shariah: bool}
	 */
	public static function get_flags( string $symbol ): array {
		if ( null === self::$lookup ) {
			$kse100_set  = array_fill_keys( self::KSE100, true );
			$kmi30_set   = array_fill_keys( self::KMI30, true );
			$shariah_set = array_fill_keys( self::SHARIAH, true );

			$all_syms = array_unique( array_merge( self::KSE100, self::KMI30, self::SHARIAH ) );
			self::$lookup = array();
			foreach ( $all_syms as $sym ) {
				self::$lookup[ $sym ] = array(
					'is_kse100'  => isset( $kse100_set[ $sym ] ),
					'is_kmi30'   => isset( $kmi30_set[ $sym ] ),
					'is_shariah' => isset( $shariah_set[ $sym ] ) || isset( $kmi30_set[ $sym ] ),
				);
			}
		}

		$sym   = strtoupper( trim( $symbol ) );
		$flags = self::$lookup[ $sym ] ?? array(
			'is_kse100'  => false,
			'is_kmi30'   => false,
			'is_shariah' => false,
		);

		/**
		 * Filter fallback index & Shariah membership flags for a PSX symbol.
		 *
		 * @param array{is_kse100: bool, is_kmi30: bool, is_shariah: bool} $flags  Membership flags.
		 * @param string                                                   $symbol Uppercase ticker.
		 */
		$filtered = apply_filters( 'spfpsx_index_membership', $flags, $sym );

		return is_array( $filtered ) ? $filtered : $flags;
	}
}
