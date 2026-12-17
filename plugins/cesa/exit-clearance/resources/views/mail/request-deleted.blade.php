<!DOCTYPE html>
<html>
  <head>
    <meta charset="utf-8">
  </head>
  <body style="margin:0; padding:0; font-family: Arial, sans-serif; color:#333;">
    <table cellpadding="0" cellspacing="0" width="100%">
      <tr>
        <td width="100%" style="background:#f2f2f2; padding:24px;">
          <table cellpadding="0" cellspacing="0" width="100%" style="background:#fff; border-radius:6px; overflow:hidden;">
            <tr>
              <td style="background:#B32324; color:#fff; text-align:center; padding:18px 24px;">
                <h1 style="margin:0; font-size:20px; color:#fff;">Exit Clearance Dihapus</h1>
              </td>
            </tr>
            <tr>
              <td style="padding:24px;">
                <p style="margin-top:0;">
                  {{ $approverName ?? 'Approver' }}, pengajuan exit clearance berikut sudah dihapus{{ filled($details['deleted_by'] ?? null) ? ' oleh '.$details['deleted_by'] : '' }}.
                  Persetujuan Anda tidak diperlukan lagi dan link approval sebelumnya tidak perlu diproses.
                </p>

                <table style="width:100%; border-collapse:collapse; margin:12px 0;">
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">UID</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $details['uid'] ?? '-' }}</td>
                  </tr>
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">Nama Lengkap</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $details['name'] ?? '-' }}</td>
                  </tr>
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">Divisi</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $details['department'] ?? '-' }}</td>
                  </tr>
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">Posisi Pekerjaan</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $details['position'] ?? '-' }}</td>
                  </tr>
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">Tahap Persetujuan</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $approverTitle ?? '-' }}</td>
                  </tr>
                  <tr>
                    <td style="padding:6px 10px; border:1px solid #ddd; width:35%; font-weight:bold;">Dihapus oleh</td>
                    <td style="padding:6px 10px; border:1px solid #ddd;">{{ $details['deleted_by'] ?? '-' }}</td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
