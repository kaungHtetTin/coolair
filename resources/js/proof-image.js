export const PROOF_IMAGE_LIMIT=250000;

export async function compressProofImage(file,{transparent=false}={}) {
  if(!['image/jpeg','image/png','image/webp'].includes(file.type))throw new Error('Choose a JPEG, PNG, or WebP proof image.');
  if(file.size>40*1024*1024)throw new Error('Choose an image smaller than 40 MB.');
  const bitmap=await createImageBitmap(file,{imageOrientation:'from-image'});
  try {
    const canvas=document.createElement('canvas');
    let scale=Math.min(1,2000/Math.max(bitmap.width,bitmap.height));
    for(let step=0;step<16;step++) {
      canvas.width=Math.max(1,Math.round(bitmap.width*scale));canvas.height=Math.max(1,Math.round(bitmap.height*scale));
      const context=canvas.getContext('2d');if(!transparent){context.fillStyle='#fff';context.fillRect(0,0,canvas.width,canvas.height);}context.drawImage(bitmap,0,0,canvas.width,canvas.height);
      for(const quality of transparent?[1]:[.88,.75,.6,.45]) {
        const blob=await new Promise(resolve=>canvas.toBlob(resolve,transparent?'image/png':'image/jpeg',quality));
        if(blob&&blob.size<=PROOF_IMAGE_LIMIT) {
          const data=await new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=()=>reject(new Error('Could not read the proof image.'));reader.readAsDataURL(blob);});
          return {data,size:blob.size,name:file.name.replace(/\.[^.]+$/,'')+(transparent?'.png':'.jpg')};
        }
      }
      scale*=.75;
    }
    throw new Error('Could not compress this image to 250 KB. Choose another image.');
  } finally {bitmap.close();}
}
