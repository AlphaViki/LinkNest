/**
 * Crop a picked photo to a centred square and shrink it, so phone photos of
 * any size fit the 2 MB profile photo limit. Rejects if it is not an image the
 * browser can read.
 */
export async function shrinkPhoto(file, size = 512) {
  // createImageBitmap turns phone photos the right way up
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
  const side   = Math.min(bitmap.width, bitmap.height)

  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = size
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff' // JPEG has no transparency
  ctx.fillRect(0, 0, size, size)
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(bitmap, (bitmap.width - side) / 2, (bitmap.height - side) / 2, side, side, 0, 0, size, size)
  bitmap.close()

  const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.88))
  if (!blob) throw new Error('Could not read the photo')
  return new File([blob], 'avatar.jpg', { type: 'image/jpeg' })
}
